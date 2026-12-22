/**
 * LECTURE DU FICHIER — transforme le JSON exporté du chiffrage en objets simples.
 *
 *     Affaire  →  Familles  →  Groupes  →  Lignes
 *
 * Le reste de l'application ne touche jamais au JSON : il utilise ces objets,
 * dont tous les champs sont déjà vérifiés et prêts à afficher.
 */
import { euros, nombre } from './format';

/** Un chiffre à afficher dans une fiche : « Montage » / « 2 594,77 € ». */
export type Chiffre = { libelle: string; valeur: string };

/** Une ligne d'un groupe : c'est sur elle qu'on saisit l'avancement. */
export type Ligne = {
  id: string;
  /** Repère (tag P&ID), vide s'il n'y en a pas. */
  repere: string;
  nom: string;
  /** « Tuyauterie · IDEM Inox 316L » */
  resume: string;
  /** Prix + montage de la ligne : la base de tous les pourcentages (voir prixDeLaLigne). */
  prix: number;
  chiffres: Chiffre[];
  /** Articles de la ligne, déjà mis en phrase. */
  articles: string[];
};

export type Groupe = {
  id: string;
  nom: string;
  /** CLA, BAE, BTE… */
  famille: string;
  lignes: Ligne[];
  chiffres: Chiffre[];
  /** Postes qui ne sont pas « inclus », ex. « supportage : exclu ». Vide si tout est inclus. */
  statuts: string;
};

/** Une famille regroupe les groupes du même poste : CLA, BAE, BTE… */
export type Famille = {
  nom: string;
  /** Ses groupes, triés par nom. */
  groupes: Groupe[];
  /** Toutes les lignes de ses groupes, pour calculer son avancement. */
  lignes: Ligne[];
};

export type Affaire = {
  titre: string;
  sousTitre: string;
  /** Chiffres de l'affaire entière. Vide si le fichier n'a pas de totaux. */
  chiffres: Chiffre[];
  familles: Famille[];
  /** Tous les groupes de l'affaire. */
  groupes: Groupe[];
  /** Toutes les lignes de l'affaire, pour calculer son avancement. */
  lignes: Ligne[];
};

/** Un objet du JSON, dont on ne connaît pas encore le contenu. */
type Brut = Record<string, unknown>;

/**
 * PRIX D'UNE LIGNE — la base de tous les pourcentages d'avancement.
 *
 * C'est le PRIX de la ligne + son MONTAGE : les champs « total » et « montage » de l'export.
 * Exemple : 10 969,21 € de prix + 2 594,77 € de montage = 13 563,98 €.
 *
 * Si la base change un jour, modifier ensemble les trois éléments ci-dessous.
 */
function prixDeLaLigne(brut: Brut): number {
  return lireNombre(brut.total) + lireNombre(brut.montage);
}

/** Petit mot affiché après les montants : « 13 563,98 € (prix + montage) ». */
export const NOM_DU_PRIX = '(prix + montage)';

/** Phrase affichée dans l'application pour expliquer ce prix. */
export const EXPLICATION_DU_PRIX =
  'C’est son prix dans le chiffrage (le total) + son montage. Une ligne à 10 000 € de prix et 2 000 € de montage compte pour 12 000 €.';

/** Lit le texte du fichier. Renvoie null s'il n'y a pas de fichier ou si ce n'est pas du JSON. */
export function lireAffaire(texteDuFichier: string | null): Affaire | null {
  if (texteDuFichier === null) return null;

  let racine: unknown;
  try {
    racine = JSON.parse(texteDuFichier);
  } catch {
    return null;
  }

  const fichier = lireObjet(racine);
  const infos = lireObjet(fichier.affaire);
  const revision = lireTexte(infos.revision);

  // Les groupes sont dans « groupes », ou directement à la racine si le fichier est un tableau.
  const groupes = lireListe(Array.isArray(racine) ? racine : fichier.groupes).map(lireGroupe);

  // On range chaque groupe dans sa famille, et on note au passage toutes les lignes.
  const familles: Famille[] = [];
  const lignes: Ligne[] = [];

  for (const groupe of groupes) {
    let famille = familles.find((candidate) => candidate.nom === groupe.famille);
    if (famille === undefined) {
      famille = { nom: groupe.famille, groupes: [], lignes: [] };
      familles.push(famille);
    }

    famille.groupes.push(groupe);
    famille.lignes.push(...groupe.lignes);
    lignes.push(...groupe.lignes);
  }

  // Dans chaque famille, les groupes sont triés par nom (« ISO 2 » avant « ISO 10 »).
  for (const famille of familles) {
    famille.groupes.sort((a, b) => a.nom.localeCompare(b.nom, 'fr', { numeric: true }));
  }

  return {
    titre: lireTexte(infos.nom) || 'Suivi affaire',
    sousTitre: [lireTexte(infos.reference), lireTexte(infos.client), revision && `rév. ${revision}`]
      .filter((morceau) => morceau !== '')
      .join(' · '),
    chiffres: estObjet(fichier.totaux) ? lireChiffres(fichier.totaux) : [],
    familles,
    groupes,
    lignes,
  };
}

/** Vrai si le groupe contient le texte recherché : dans son nom, ou dans le repère ou le nom d'une de ses lignes. */
export function groupeContient(groupe: Groupe, recherche: string): boolean {
  const texte = recherche.trim().toLowerCase();
  if (texte === '') return true;

  if (groupe.nom.toLowerCase().includes(texte)) return true;
  return groupe.lignes.some((ligne) => `${ligne.repere} ${ligne.nom}`.toLowerCase().includes(texte));
}

function lireGroupe(brut: Brut, rang: number): Groupe {
  const id = lireIdentifiant(brut.id, String(rang));
  const nom = lireTexte(brut.nom).replace(/\s+/g, ' ') || 'Groupe sans nom';
  const lignes = lireListe(brut.lignes).map((ligne, rangLigne) => lireLigne(ligne, `${id}/${rangLigne}`));

  return {
    id,
    nom,
    // La famille est le poste du groupe, sinon le premier mot de son nom (« BTE ISO 2004 » → « BTE »).
    famille: (lireTexte(brut.poste) || nom.split(' ')[0]).toUpperCase(),
    // Un groupe sans ligne est traité comme une seule ligne : lui-même.
    lignes: lignes.length > 0 ? lignes : [lireLigne(brut, id)],
    chiffres: lireChiffres(brut),
    statuts: Object.entries(lireObjet(brut.statuts))
      .filter(([, statut]) => typeof statut === 'string' && statut !== 'inclus')
      .map(([poste, statut]) => `${poste} : ${String(statut)}`)
      .join(' · '),
  };
}

function lireLigne(brut: Brut, idDeSecours: string): Ligne {
  const type = lireTexte(brut.type);
  const typeLisible = type === 'LIGNE_TUYAUTERIE' ? 'Tuyauterie' : type === 'EQUIPEMENT' ? 'Équipement' : type;

  return {
    id: lireIdentifiant(brut.id, idDeSecours),
    repere: lireTexte(brut.tagPid),
    nom: lireTexte(brut.nom) || 'Ligne sans nom',
    resume: [typeLisible, lireTexte(brut.spec)].filter((morceau) => morceau !== '').join(' · '),
    prix: prixDeLaLigne(brut),
    chiffres: lireChiffres(brut),
    articles: lireListe(brut.articles).map(lireArticle),
  };
}

/** « 1 u · pompe immergée · REC-PCS-1111 » */
function lireArticle(brut: Brut): string {
  return [
    `${nombre(lireNombre(brut.quantite), 3)} ${lireTexte(brut.unite)}`.trim(),
    lireTexte(brut.designation) || 'Article',
    lireTexte(brut.tagPid),
    lireTexte(brut.note),
  ]
    .filter((morceau) => morceau !== '')
    .join(' · ');
}

/** Les chiffres d'une ligne, d'un groupe ou de l'affaire : ces trois niveaux ont les mêmes champs. */
function lireChiffres(brut: Brut): Chiffre[] {
  const chiffres: Chiffre[] = [
    { libelle: 'Total', valeur: euros(lireNombre(brut.total)) },
    { libelle: 'Fourniture', valeur: euros(lireNombre(brut.fourniture)) },
    { libelle: 'Préfa', valeur: euros(lireNombre(brut.prefa)) },
    { libelle: 'Montage', valeur: euros(lireNombre(brut.montage)) },
    { libelle: 'Supportage', valeur: euros(lireNombre(brut.supportage)) },
    { libelle: 'Heures montage', valeur: `${nombre(lireNombre(brut.heuresMontage), 3)} h` },
    { libelle: 'Poids', valeur: `${nombre(lireNombre(brut.poids), 3)} kg` },
    { libelle: 'Pouces', valeur: nombre(lireNombre(brut.pouces), 3) },
  ];

  if (typeof brut.nbComposants === 'number') {
    chiffres.push({ libelle: 'Composants', valeur: nombre(brut.nbComposants) });
  }
  if (lireNombre(brut.coefAjustement) !== 0) {
    chiffres.push({ libelle: 'Coef. ajustement', valeur: nombre(lireNombre(brut.coefAjustement), 3) });
  }
  return chiffres;
}

// --- Petites fonctions de lecture : elles renvoient toujours une valeur utilisable, ---
// --- même si le champ manque ou n'a pas le bon type dans le fichier.               ---

function estObjet(valeur: unknown): valeur is Brut {
  return typeof valeur === 'object' && valeur !== null && !Array.isArray(valeur);
}

/** L'objet, ou un objet vide. */
function lireObjet(valeur: unknown): Brut {
  return estObjet(valeur) ? valeur : {};
}

/** La liste des objets d'un tableau, ou une liste vide. */
function lireListe(valeur: unknown): Brut[] {
  return Array.isArray(valeur) ? valeur.filter(estObjet) : [];
}

/** Le texte, ou un texte vide. */
function lireTexte(valeur: unknown): string {
  return typeof valeur === 'string' ? valeur.trim() : '';
}

/** Le nombre, ou 0. */
function lireNombre(valeur: unknown): number {
  return typeof valeur === 'number' && Number.isFinite(valeur) ? valeur : 0;
}

/** L'identifiant du fichier, ou celui de secours s'il n'y en a pas. */
function lireIdentifiant(valeur: unknown, secours: string): string {
  return typeof valeur === 'string' || typeof valeur === 'number' ? String(valeur) : secours;
}
