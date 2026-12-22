import { ThemedText } from '@/components/themed-text';
import { ThemedView } from '@/components/themed-view';
import { MaxContentWidth, Spacing } from '@/constants/theme';
import {
    chargerAvancements,
    chargerImport,
    enregistrerAvancement,
    enregistrerImport,
    supprimerAffaire,
} from '@/db/suivi';
import { useTheme } from '@/hooks/use-theme';
import * as DocumentPicker from "expo-document-picker";
import { type ComponentRef, useRef, useState, useSyncExternalStore } from 'react';
import { Alert, Modal, Pressable, ScrollView, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

type JsonValue =
    | string
    | number
    | boolean
    | null
    | JsonValue[]
    | { [key: string]: JsonValue };

function isRecord(value: JsonValue): value is { [key: string]: JsonValue } {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function montant(value: JsonValue | undefined): number {
    return typeof value === 'number' && Number.isFinite(value) ? value : 0;
}

type Enregistrement = { [key: string]: JsonValue };

function nombre(value: number, decimales = 0): string {
    return value.toLocaleString('fr-FR', { maximumFractionDigits: decimales });
}

/**
 * Chiffres d'un groupe, d'une ligne ou de l'affaire entière : ces trois niveaux portent
 * les mêmes champs dans l'export (total, fourniture, préfa, montage, supportage, poids, pouces, heures).
 */
function chiffresDe(source: Enregistrement): { libelle: string; valeur: string }[] {
    const chiffres = [
        { libelle: 'Total', valeur: `${nombre(montant(source.total), 2)} €` },
        { libelle: 'Fourniture', valeur: `${nombre(montant(source.fourniture), 2)} €` },
        { libelle: 'Préfa', valeur: `${nombre(montant(source.prefa), 2)} €` },
        { libelle: 'Montage', valeur: `${nombre(montant(source.montage), 2)} €` },
        { libelle: 'Supportage', valeur: `${nombre(montant(source.supportage), 2)} €` },
        { libelle: 'Heures montage', valeur: `${nombre(montant(source.heuresMontage), 1)} h` },
        { libelle: 'Poids', valeur: `${nombre(montant(source.poids), 1)} kg` },
        { libelle: 'Pouces', valeur: nombre(montant(source.pouces), 1) },
    ];

    if (typeof source.nbComposants === 'number') {
        chiffres.push({ libelle: 'Composants', valeur: nombre(source.nbComposants) });
    }
    if (typeof source.coefAjustement === 'number' && source.coefAjustement !== 0) {
        chiffres.push({ libelle: 'Coef. ajustement', valeur: nombre(source.coefAjustement, 2) });
    }
    return chiffres;
}

/** Libellé lisible du type d'une ligne de l'export. */
function typeDeLigne(source: Enregistrement): string {
    if (source.type === 'LIGNE_TUYAUTERIE') return 'Tuyauterie';
    if (source.type === 'EQUIPEMENT') return 'Équipement';
    return typeof source.type === 'string' ? source.type : '';
}

/** Postes d'un groupe qui ne sont pas « inclus » (ex. « supportage : exclu »). Vide si tout est inclus. */
function statutsParticuliers(source: Enregistrement): string {
    if (source.statuts === undefined || !isRecord(source.statuts)) return '';

    return Object.entries(source.statuts)
        .filter(([, statut]) => typeof statut === 'string' && statut !== 'inclus')
        .map(([poste, statut]) => `${poste} : ${String(statut)}`)
        .join(' · ');
}

function euros(value: number): string {
    return `${nombre(value, 2)} €`;
}

function pourcentage(value: number): string {
    return `${value.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`;
}

/** Un élément est terminé à 100 % (avec une petite tolérance pour les arrondis de calcul). */
function estTermine(pourcent: number): boolean {
    return pourcent >= 99.995;
}

/** Une ligne d'un groupe (sous-groupe) : c'est sur elle qu'on saisit l'avancement. */
type Ligne = { id: string; nom: string; tag: string; total: number; brut: Enregistrement };

/** Extrait les lignes d'un groupe du JSON (tableau `lignes`). */
function lignesDuGroupe(groupe: Enregistrement, idGroupe: string): Ligne[] {
    if (!Array.isArray(groupe.lignes)) return [];

    const lignes: Ligne[] = [];
    groupe.lignes.forEach((item, index) => {
        if (!isRecord(item)) return;
        lignes.push({
            id: String(item.id ?? `${idGroupe}/${index}`),
            nom: String(item.nom ?? 'Ligne sans nom'),
            tag: typeof item.tagPid === 'string' ? item.tagPid : '',
            total: montant(item.total),
            brut: item,
        });
    });
    return lignes;
}

/** Famille d'un groupe : son poste s'il est renseigné, sinon le premier mot de son nom (« BTE ISO 2004 » → « BTE »). */
function familleDuGroupe(groupe: Enregistrement): string {
    if (typeof groupe.poste === 'string' && groupe.poste.trim() !== '') return groupe.poste.trim().toUpperCase();

    const premierMot = String(groupe.nom ?? '').trim().split(/\s+/)[0] ?? '';
    return premierMot !== '' ? premierMot.toUpperCase() : 'AUTRES';
}

/**
 * Moyenne pondérée : chaque élément compte selon son poids (ici son prix).
 * Exemple : 100 % sur 9 000 € et 0 % sur 1 000 € donnent 90 %, pas 50 %.
 */
function avancementPondere(elements: { poids: number; pourcent: number }[]): number {
    if (elements.length === 0) return 0;

    const poidsTotal = elements.reduce((somme, element) => somme + element.poids, 0);

    // Aucun prix connu : on retombe sur une moyenne simple.
    if (poidsTotal <= 0) {
        return elements.reduce((somme, element) => somme + element.pourcent, 0) / elements.length;
    }

    return elements.reduce((somme, element) => somme + element.poids * element.pourcent, 0) / poidsTotal;
}

/** Barre d'avancement : un fond gris et une partie colorée de largeur `pourcent` %. Verte une fois à 100 %. */
function Barre({ pourcent, epaisseur = 3 }: { pourcent: number; epaisseur?: number }) {
    const theme = useTheme();

    return (
        <View style={{ height: epaisseur, borderRadius: epaisseur / 2, overflow: 'hidden', backgroundColor: theme.backgroundSelected }}>
            <View
                style={{
                    width: `${pourcent}%`,
                    height: '100%',
                    borderRadius: epaisseur / 2,
                    backgroundColor: estTermine(pourcent) ? theme.success : theme.accent,
                }}
            />
        </View>
    );
}

/** Tableau de chiffres : une rangée par chiffre, libellé à gauche, valeur alignée à droite. */
function Chiffres({ source }: { source: Enregistrement }) {
    return (
        <View>
            {chiffresDe(source).map((chiffre) => (
                <View key={chiffre.libelle} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: Spacing.three, paddingVertical: 3 }}>
                    <ThemedText type="small" themeColor="textSecondary" style={{ fontSize: 13, lineHeight: 18, fontWeight: 400 }}>
                        {chiffre.libelle}
                    </ThemedText>
                    <ThemedText type="small" style={{ fontSize: 13, lineHeight: 18, fontWeight: 500, fontVariant: ['tabular-nums'] }}>
                        {chiffre.valeur}
                    </ThemedText>
                </View>
            ))}
        </View>
    );
}

/** Case à cocher : vide à 0 %, trait bleu en cours, verte cochée à 100 %. Un appui bascule entre 100 % et 0 %. */
function Case({ pourcent, onPress }: { pourcent: number; onPress: () => void }) {
    const theme = useTheme();
    const termine = estTermine(pourcent);

    return (
        <Pressable
            onPress={onPress}
            hitSlop={10}
            accessibilityRole="checkbox"
            accessibilityState={{ checked: termine ? true : pourcent > 0 ? 'mixed' : false }}
            accessibilityLabel={termine ? 'Remettre à 0 %' : 'Marquer comme terminé'}
            style={{
                width: 22,
                height: 22,
                borderRadius: 7,
                alignItems: 'center',
                justifyContent: 'center',
                borderWidth: termine ? 0 : 1.5,
                borderColor: pourcent > 0 ? theme.accent : theme.textSecondary,
                backgroundColor: termine ? theme.success : 'transparent',
            }}
        >
            {termine ? (
                <ThemedText themeColor="background" style={{ fontSize: 13, lineHeight: 16, fontWeight: 700 }}>✓</ThemedText>
            ) : pourcent > 0 ? (
                <View style={{ width: 9, height: 2, backgroundColor: theme.accent }} />
            ) : null}
        </Pressable>
    );
}

/** Champ de saisie d'un pourcentage d'avancement (0 à 100). */
function ChampAvancement({ valeur, onChange }: { valeur: number; onChange: (valeur: number) => void }) {
    const theme = useTheme();
    // Texte en cours de frappe ; null quand on ne tape pas : le champ montre alors la valeur enregistrée.
    const [saisie, setSaisie] = useState<string | null>(null);
    const [invalide, setInvalide] = useState(false);

    const texteValeur = valeur === 0 ? '' : String(Math.round(valeur * 10) / 10).replace('.', ',');

    const saisir = (nouveauTexte: string) => {
        setSaisie(nouveauTexte);

        // Champ vidé : l'avancement revient à 0.
        if (nouveauTexte.trim() === '') {
            setInvalide(false);
            onChange(0);
            return;
        }

        const nombre = Number(nouveauTexte.replace(',', '.'));
        const correct = Number.isFinite(nombre) && nombre >= 0 && nombre <= 100;
        setInvalide(!correct);
        if (correct) onChange(nombre);
    };

    return (
        <View
            style={{
                flexDirection: 'row',
                alignItems: 'center',
                gap: Spacing.half,
                paddingHorizontal: Spacing.two,
                borderWidth: 1,
                borderColor: invalide ? theme.danger : saisie !== null ? theme.accent : theme.border,
                borderRadius: 8,
                backgroundColor: theme.background,
            }}
        >
            <TextInput
                value={saisie ?? texteValeur}
                onChangeText={saisir}
                onFocus={() => setSaisie(texteValeur)}
                onBlur={() => { setSaisie(null); setInvalide(false); }}
                keyboardType="decimal-pad"
                placeholder="0"
                placeholderTextColor={theme.textSecondary}
                maxLength={5}
                selectTextOnFocus
                accessibilityLabel="Avancement en pourcentage"
                style={{
                    width: 38,
                    paddingVertical: Spacing.one + Spacing.half,
                    textAlign: 'right',
                    color: theme.text,
                    fontVariant: ['tabular-nums'],
                    fontSize: 14,
                    fontWeight: 600,
                    outline: 'none'
                }}
            />
            <ThemedText type="small" themeColor="textSecondary" style={{ fontSize: 13 }}>%</ThemedText>
        </View>
    );
}

/** Relit dans la base ce qui avait été enregistré lors des utilisations précédentes. */
function lireBase(): { jsonData: JsonValue | null; avancements: Record<string, number> } {
    try {
        const texte = chargerImport();
        return {
            jsonData: texte === null ? null : JSON.parse(texte),
            avancements: chargerAvancements(),
        };
    } catch (err) {
        console.error("Erreur lors de la lecture de la base :", err);
        return { jsonData: null, avancements: {} };
    }
}

const sansAbonnement = () => () => {};

export default function HomeScreen() {
    // Sur le web, la page est d'abord fabriquée par le serveur, qui n'a pas accès aux données
    // enregistrées dans le navigateur. `pret` vaut false pendant ce premier rendu, puis true :
    // on n'affiche le suivi (qui relit les données) qu'à ce moment-là, pour que le serveur et
    // le navigateur produisent d'abord la même page. Sur téléphone, `pret` vaut true tout de suite.
    const pret = useSyncExternalStore(sansAbonnement, () => true, () => false);

    if (!pret) return <ThemedView style={{ flex: 1 }} />;
    return <Suivi />;
}

function Suivi() {
    const theme = useTheme();
    const insets = useSafeAreaInsets();

    // Au lancement : lireBase s'exécute une seule fois et relit le dernier import et les avancements.
    const [depart] = useState(lireBase);

    const [jsonData, setJsonData] = useState<JsonValue | null>(depart.jsonData);

    // Afin d'enregistrer les avancements
    const [avancements, setAvancement] = useState<Record<string, number>>(depart.avancements);

    // Groupes dépliés (on voit leurs lignes) : { idGroupe: true }.
    const [ouverts, setOuverts] = useState<Record<string, boolean>>({});

    // Lignes dont on a ouvert la fiche de détail : { idLigne: true }.
    const [fiches, setFiches] = useState<Record<string, boolean>>({});

    // Filtres de la liste : texte recherché et famille choisie (null = toutes).
    const [recherche, setRecherche] = useState('');
    const [familleChoisie, setFamilleChoisie] = useState<string | null>(null);

    // Affaire dont l'avancement vient d'être enregistré : sert à afficher le message de confirmation.
    const [confirmeId, setConfirmeId] = useState<string | null>(null);
    const minuterie = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Bouton « remonter en haut » : visible seulement après avoir défilé un peu.
    const defilement = useRef<ComponentRef<typeof ScrollView>>(null);
    const [remonterVisible, setRemonterVisible] = useState(false);

    // Fenêtre de confirmation avant de supprimer l'affaire.
    const [suppressionOuverte, setSuppressionOuverte] = useState(false);

    const exportData = jsonData !== null && isRecord(jsonData) ? jsonData : null;

    const affaires = Array.isArray(jsonData)
        ? jsonData
        : exportData && Array.isArray(exportData.groupes)
            ? exportData.groupes
            : [];

    // Pour chaque groupe : ses lignes et son avancement, pondéré par le prix de chaque ligne.
    const groupes = affaires.flatMap((item, index) => {
        if (!isRecord(item)) return [];

        const id = String(item.id ?? index);
        const lignes = lignesDuGroupe(item, id);
        const pourcent = lignes.length > 0
            ? avancementPondere(lignes.map((ligne) => ({ poids: ligne.total, pourcent: avancements[ligne.id] ?? 0 })))
            : avancements[id] ?? 0; // groupe sans ligne : avancement saisi directement sur le groupe

        return [{
            id,
            nom: String(item.nom ?? 'Groupe sans nom').trim().replace(/\s+/g, ' '),
            famille: familleDuGroupe(item),
            total: lignes.length > 0 ? lignes.reduce((somme, ligne) => somme + ligne.total, 0) : montant(item.total),
            lignes,
            pourcent,
            brut: item,
        }];
    });

    // Avancement de toute l'affaire : chaque groupe pèse selon son prix.
    const pourcentGlobal = avancementPondere(groupes.map((groupe) => ({ poids: groupe.total, pourcent: groupe.pourcent })));

    const pickjsondocument = async () => {
        try {
            const result = await DocumentPicker.getDocumentAsync({
                type: "application/json",
                copyToCacheDirectory: true,
                multiple: false
            })

            if (result.canceled) {
                return;
            }

            const asset = result.assets[0];

            const isJsonFile = asset.name.toLowerCase().endsWith(".json");

            if (!isJsonFile) {
                Alert.alert(
                    "Fichier invalide",
                    "Veuillez sélectionner un fichier avec l'extension .json."
                );
                return;
            }

            const response = await fetch(asset.uri);
            const text = await response.text();

            let parsedJson: JsonValue;

            try {
                parsedJson = JSON.parse(text);
            } catch {
                Alert.alert(
                    "JSON invalide",
                    "Le fichier sélectionné ne contient pas un JSON valide."
                );
                return;
            }

            setJsonData(parsedJson);
            enregistrerImport(text);
            Alert.alert("Succès", `${asset.name} a été importé.`);
        } catch (err) {
            console.error("Erreur lors de la sélection du fichier :", err);
            Alert.alert(
                "Erreur",
                "Impossible de sélectionner ou de lire le fichier."
            );
        }
    }

    const changerAvancement = (id: string, pourcent: number) => {
        setAvancement((precedent) => ({ ...precedent, [id]: pourcent }));

        try {
            enregistrerAvancement(id, pourcent);

            // Confirmation affichée sur la carte, puis masquée au bout de 2 secondes.
            setConfirmeId(id);
            if (minuterie.current !== null) clearTimeout(minuterie.current);
            minuterie.current = setTimeout(() => setConfirmeId(null), 2000);
        } catch (err) {
            console.error("Erreur lors de l'enregistrement de l'avancement :", err);
            Alert.alert("Erreur", "L'avancement n'a pas pu être enregistré.");
        }
    }

    // Suppression de l'affaire, après confirmation dans la fenêtre : on vide la base puis l'écran.
    const supprimer = () => {
        try {
            supprimerAffaire();
            setJsonData(null);
            setAvancement({});
            setOuverts({});
            setFiches({});
            setRecherche('');
            setFamilleChoisie(null);
            setSuppressionOuverte(false);
        } catch (err) {
            console.error("Erreur lors de la suppression de l'affaire :", err);
            Alert.alert("Erreur", "L'affaire n'a pas pu être supprimée.");
        }
    }

    // Groupes affichés : ceux de la famille choisie qui contiennent le texte recherché
    // (dans leur nom, ou dans le repère / le nom d'une de leurs lignes).
    const texteCherche = recherche.trim().toLowerCase();
    const groupesAffiches = groupes.filter((groupe) => {
        if (familleChoisie !== null && groupe.famille !== familleChoisie) return false;
        if (texteCherche === '') return true;
        return groupe.nom.toLowerCase().includes(texteCherche)
            || groupe.lignes.some((ligne) => `${ligne.tag} ${ligne.nom}`.toLowerCase().includes(texteCherche));
    });

    // Familles de l'affaire (CLA, BAE, BTE…) : avancement pondéré pour les filtres,
    // et groupes à afficher, triés par nom, pour les sections de la liste.
    const familles = [...new Set(groupes.map((groupe) => groupe.famille))].map((nom) => {
        const membres = groupes.filter((groupe) => groupe.famille === nom);
        return {
            nom,
            nombre: membres.length,
            pourcent: avancementPondere(membres.map((groupe) => ({ poids: groupe.total, pourcent: groupe.pourcent }))),
            total: membres.reduce((somme, groupe) => somme + groupe.total, 0),
            realise: membres.reduce((somme, groupe) => somme + (groupe.total * groupe.pourcent) / 100, 0),
            affiches: groupesAffiches
                .filter((groupe) => groupe.famille === nom)
                .sort((a, b) => a.nom.localeCompare(b.nom, 'fr', { numeric: true })),
        };
    });

    const nombreTermines = groupes.filter((groupe) => estTermine(groupe.pourcent)).length;
    const nombreEnCours = groupes.filter((groupe) => groupe.pourcent > 0 && !estTermine(groupe.pourcent)).length;
    const nombreAFaire = groupes.length - nombreTermines - nombreEnCours;

    // Montants : prix de toute l'affaire, et part déjà réalisée d'après les avancements saisis.
    const montantTotal = groupes.reduce((somme, groupe) => somme + groupe.total, 0);
    const montantRealise = groupes.reduce((somme, groupe) => somme + (groupe.total * groupe.pourcent) / 100, 0);

    const infosAffaire = exportData && exportData.affaire !== undefined && isRecord(exportData.affaire) ? exportData.affaire : null;
    const titre = infosAffaire && typeof infosAffaire.nom === 'string' ? infosAffaire.nom : 'Suivi affaire';
    const sousTitre = infosAffaire
        ? [infosAffaire.reference, infosAffaire.client, infosAffaire.revision ? `rév. ${String(infosAffaire.revision)}` : null]
            .filter((valeur) => typeof valeur === 'string' && valeur !== '')
            .join(' · ')
        : '';
    const totaux = exportData && exportData.totaux !== undefined && isRecord(exportData.totaux) ? exportData.totaux : null;

    // Styles partagés. L'écran est une liste aérée : des marges larges, très peu de traits.
    const marge = { paddingHorizontal: 20 } as const;
    const petit = { fontSize: 12, lineHeight: 16, fontWeight: 400 } as const;
    const chiffre = { fontVariant: ['tabular-nums'] } as const;
    const separateur = { borderTopWidth: 1, borderTopColor: theme.border } as const;

    const bouton = { paddingVertical: 7, paddingHorizontal: 14, borderRadius: 999, borderWidth: 1 } as const;
    const texteBouton = { fontSize: 13, lineHeight: 18, fontWeight: 600 } as const;

    const basculerFiche = (id: string) => setFiches((precedent) => ({ ...precedent, [id]: precedent[id] !== true }));

    return (
        <ThemedView style={{ flex: 1 }}>
            <ScrollView
                ref={defilement}
                keyboardShouldPersistTaps="handled"
                scrollEventThrottle={32}
                onScroll={(evenement) => {
                    // Le bouton apparaît dès qu'on a défilé un peu, et disparaît une fois revenu en haut.
                    const visible = evenement.nativeEvent.contentOffset.y > 160;
                    if (visible !== remonterVisible) setRemonterVisible(visible);
                }}
                contentContainerStyle={{ paddingBottom: insets.bottom + Spacing.six + 48 }}
            >
                <View style={{ width: '100%', maxWidth: MaxContentWidth, alignSelf: 'center' }}>
                    {/* En-tête : marque, nom de l'affaire et import */}
                    <View style={[marge, { gap: Spacing.two, paddingTop: insets.top + Spacing.three, paddingBottom: Spacing.four }]}>
                        <View style={{ flexDirection: 'row', alignItems: 'center', gap: Spacing.two }}>
                            <ThemedText style={{ flex: 1, fontSize: 11, lineHeight: 14, fontWeight: 700, letterSpacing: 1.4, color: theme.accent }}>
                                IDEM-EAU · ORGON
                            </ThemedText>

                            {jsonData !== null && (
                                <Pressable
                                    onPress={() => setSuppressionOuverte(true)}
                                    accessibilityRole="button"
                                    accessibilityLabel="Supprimer l'affaire"
                                    hitSlop={8}
                                    style={({ pressed }) => [bouton, { borderColor: theme.border, opacity: pressed ? 0.6 : 1 }]}
                                >
                                    <ThemedText style={[texteBouton, { color: theme.danger }]}>Supprimer</ThemedText>
                                </Pressable>
                            )}
                            <Pressable
                                onPress={pickjsondocument}
                                accessibilityRole="button"
                                hitSlop={8}
                                style={({ pressed }) => [bouton, { borderColor: theme.border, opacity: pressed ? 0.6 : 1 }]}
                            >
                                <ThemedText style={[texteBouton, { color: theme.accent }]}>Importer</ThemedText>
                            </Pressable>
                        </View>

                        <View style={{ gap: Spacing.half }}>
                            <ThemedText numberOfLines={2} style={{ fontSize: 22, lineHeight: 28, fontWeight: 700 }}>
                                {titre}
                            </ThemedText>
                            {sousTitre !== '' && (
                                <ThemedText themeColor="textSecondary" numberOfLines={1} style={petit}>
                                    {sousTitre}
                                </ThemedText>
                            )}
                        </View>
                    </View>

                    {jsonData === null && (
                        <View style={[marge, { paddingTop: Spacing.five, gap: Spacing.one }]}>
                            <ThemedText style={{ fontSize: 16, lineHeight: 22, fontWeight: 600 }}>Aucune affaire chargée</ThemedText>
                            <ThemedText type="small" themeColor="textSecondary" style={{ fontWeight: 400 }}>
                                Importez un export JSON du chiffrage pour commencer le suivi.
                            </ThemedText>
                        </View>
                    )}

                    {jsonData !== null && groupes.length === 0 && (
                        <View style={[marge, { paddingTop: Spacing.five, gap: Spacing.one }]}>
                            <ThemedText style={{ fontSize: 16, lineHeight: 22, fontWeight: 600 }}>Aucun groupe trouvé</ThemedText>
                            <ThemedText type="small" themeColor="textSecondary" style={{ fontWeight: 400 }}>
                                Le tableau « groupes » est absent ou vide dans ce fichier.
                            </ThemedText>
                        </View>
                    )}

                    {groupes.length > 0 && (
                        <>
                            {/* Avancement de l'affaire */}
                            <View style={[marge, { gap: Spacing.two, paddingBottom: Spacing.four }]}>
                                <ThemedText style={[chiffre, { fontSize: 44, lineHeight: 48, fontWeight: 700 }]}>
                                    {pourcentage(pourcentGlobal)}
                                </ThemedText>
                                <Barre pourcent={pourcentGlobal} epaisseur={8} />
                                <View style={{ gap: Spacing.half, paddingTop: Spacing.half }}>
                                    <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>
                                        {nombre(montantRealise)} € réalisés sur {nombre(montantTotal)} €
                                    </ThemedText>
                                    <ThemedText themeColor="textSecondary" style={petit}>
                                        {nombreTermines} terminé{nombreTermines > 1 ? 's' : ''} · {nombreEnCours} en cours · {nombreAFaire} à faire
                                    </ThemedText>
                                </View>

                                {/* Chiffres de l'affaire, repliés par défaut */}
                                {totaux && (
                                    <>
                                        <Pressable
                                            onPress={() => basculerFiche('affaire')}
                                            accessibilityRole="button"
                                            accessibilityState={{ expanded: fiches.affaire === true }}
                                            hitSlop={8}
                                            style={{ alignSelf: 'flex-start', paddingTop: Spacing.one }}
                                        >
                                            <ThemedText style={{ fontSize: 13, lineHeight: 18, fontWeight: 600, color: theme.accent }}>
                                                {fiches.affaire === true ? 'Masquer les chiffres' : 'Voir les chiffres'}
                                            </ThemedText>
                                        </Pressable>
                                        {fiches.affaire === true && <Chiffres source={totaux} />}
                                    </>
                                )}
                            </View>

                            {/* Recherche */}
                            <View style={marge}>
                                <TextInput
                                    value={recherche}
                                    onChangeText={setRecherche}
                                    placeholder="Rechercher un groupe ou un repère"
                                    placeholderTextColor={theme.textSecondary}
                                    autoCorrect={false}
                                    autoCapitalize="none"
                                    clearButtonMode="while-editing"
                                    style={{
                                        paddingVertical: 10,
                                        paddingHorizontal: 14,
                                        borderRadius: 10,
                                        backgroundColor: theme.backgroundElement,
                                        color: theme.text,
                                        fontSize: 15,
                                        outline: 'none',
                                    }}
                                />
                            </View>

                            {/* Filtres par famille */}
                            <ScrollView
                                horizontal
                                showsHorizontalScrollIndicator={false}
                                keyboardShouldPersistTaps="handled"
                                contentContainerStyle={[marge, { gap: Spacing.two, paddingVertical: Spacing.three }]}
                            >
                                {[{ nom: null, libelle: 'Tous' }, ...familles.map((famille) => ({ nom: famille.nom, libelle: famille.nom }))].map((onglet) => {
                                    const choisi = familleChoisie === onglet.nom;

                                    return (
                                        <Pressable
                                            key={onglet.libelle}
                                            onPress={() => setFamilleChoisie(onglet.nom)}
                                            accessibilityRole="tab"
                                            accessibilityState={{ selected: choisi }}
                                            style={{
                                                paddingVertical: 6,
                                                paddingHorizontal: 14,
                                                borderRadius: 999,
                                                backgroundColor: choisi ? theme.accent : theme.backgroundElement,
                                            }}
                                        >
                                            <ThemedText themeColor={choisi ? 'background' : 'textSecondary'} style={{ fontSize: 13, lineHeight: 18, fontWeight: choisi ? 600 : 500 }}>
                                                {onglet.libelle}
                                            </ThemedText>
                                        </Pressable>
                                    );
                                })}
                            </ScrollView>

                            {groupesAffiches.length === 0 && (
                                <ThemedText type="small" themeColor="textSecondary" style={[marge, { paddingVertical: Spacing.three, fontWeight: 400 }]}>
                                    Aucun groupe ne correspond à cette recherche.
                                </ThemedText>
                            )}

                            {/* Une section par famille, une rangée par groupe, dépliable pour voir ses lignes */}
                            {familles.filter((famille) => famille.affiches.length > 0).map((famille) => (
                                <View key={famille.nom} style={{ paddingBottom: Spacing.three }}>
                                    <View style={[marge, { flexDirection: 'row', alignItems: 'flex-end', gap: Spacing.three, paddingTop: Spacing.two, paddingBottom: Spacing.two }]}>
                                        <View style={{ flex: 1 }}>
                                            <ThemedText style={{ fontSize: 12, lineHeight: 16, fontWeight: 700, letterSpacing: 1, color: theme.accent }}>
                                                {famille.nom}
                                            </ThemedText>
                                            <ThemedText themeColor="textSecondary" numberOfLines={1} style={[petit, chiffre]}>
                                                {famille.nombre} groupe{famille.nombre > 1 ? 's' : ''} · {nombre(famille.realise)} € sur {nombre(famille.total)} €
                                            </ThemedText>
                                        </View>
                                        <ThemedText themeColor="textSecondary" style={[chiffre, { fontSize: 13, lineHeight: 16, fontWeight: 600 }]}>
                                            {pourcentage(famille.pourcent)}
                                        </ThemedText>
                                    </View>

                                    {famille.affiches.map((groupe) => {
                                        const ouvert = ouverts[groupe.id] === true;
                                        const depliable = groupe.lignes.length > 0;
                                        const detailOuvert = fiches[groupe.id] === true;
                                        const lignesTerminees = groupe.lignes.filter((ligne) => estTermine(avancements[ligne.id] ?? 0)).length;

                                        return (
                                            <View key={groupe.id} style={{ marginHorizontal: 20, ...separateur }}>
                                                <Pressable
                                                    onPress={() => setOuverts((precedent) => ({ ...precedent, [groupe.id]: !ouvert }))}
                                                    disabled={!depliable}
                                                    accessibilityRole="button"
                                                    accessibilityState={{ expanded: ouvert }}
                                                    style={({ pressed }) => ({ gap: 6, paddingVertical: 14, opacity: pressed ? 0.6 : 1 })}
                                                >
                                                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: Spacing.three }}>
                                                        <ThemedText numberOfLines={1} style={{ flex: 1, fontSize: 15, lineHeight: 20, fontWeight: 600 }}>
                                                            {groupe.nom}
                                                        </ThemedText>
                                                        {depliable ? (
                                                            <ThemedText style={[chiffre, { fontSize: 15, lineHeight: 20, fontWeight: 600 }, estTermine(groupe.pourcent) && { color: theme.success }]}>
                                                                {pourcentage(groupe.pourcent)}
                                                            </ThemedText>
                                                        ) : (
                                                            <ChampAvancement valeur={groupe.pourcent} onChange={(valeur) => changerAvancement(groupe.id, valeur)} />
                                                        )}
                                                    </View>
                                                    <Barre pourcent={groupe.pourcent} epaisseur={4} />
                                                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: Spacing.three }}>
                                                        <ThemedText themeColor="textSecondary" style={petit}>
                                                            {depliable
                                                                ? `${lignesTerminees}/${groupe.lignes.length} ligne${groupe.lignes.length > 1 ? 's' : ''} · ${ouvert ? 'replier' : 'voir'}`
                                                                : confirmeId === groupe.id ? 'Enregistré' : ''}
                                                        </ThemedText>
                                                        <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>{nombre(groupe.total)} €</ThemedText>
                                                    </View>
                                                </Pressable>

                                                {ouvert && (
                                                    <View style={{ marginBottom: Spacing.three, borderRadius: 12, backgroundColor: theme.backgroundElement }}>
                                                        {/* Chiffres du groupe, repliés par défaut */}
                                                        <Pressable
                                                            onPress={() => basculerFiche(groupe.id)}
                                                            accessibilityRole="button"
                                                            accessibilityState={{ expanded: detailOuvert }}
                                                            style={{ flexDirection: 'row', justifyContent: 'space-between', gap: Spacing.three, paddingHorizontal: 14, paddingVertical: 10 }}
                                                        >
                                                            <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>
                                                                {pourcentage(montantTotal > 0 ? (groupe.total / montantTotal) * 100 : 0)} de l&apos;affaire
                                                            </ThemedText>
                                                            <ThemedText style={[petit, { fontWeight: 600, color: theme.accent }]}>
                                                                {detailOuvert ? 'Masquer les chiffres' : 'Voir les chiffres'}
                                                            </ThemedText>
                                                        </Pressable>
                                                        {detailOuvert && (
                                                            <View style={{ paddingHorizontal: 14, paddingBottom: 10 }}>
                                                                <ThemedText themeColor="textSecondary" style={[petit, chiffre, { paddingBottom: Spacing.one }]}>
                                                                    {euros((groupe.total * groupe.pourcent) / 100)} réalisés sur {euros(groupe.total)}
                                                                </ThemedText>
                                                                <Chiffres source={groupe.brut} />
                                                                {statutsParticuliers(groupe.brut) !== '' && (
                                                                    <ThemedText themeColor="textSecondary" style={[petit, { paddingTop: Spacing.one }]}>
                                                                        {statutsParticuliers(groupe.brut)}
                                                                    </ThemedText>
                                                                )}
                                                            </View>
                                                        )}

                                                        {/* Une rangée par ligne du groupe */}
                                                        {groupe.lignes.map((ligne) => {
                                                            const pourcentLigne = avancements[ligne.id] ?? 0;
                                                            const ficheOuverte = fiches[ligne.id] === true;
                                                            // Poids de la ligne dans le groupe : sa part du prix (une ligne à 10 000 € pèse deux fois plus qu'une à 5 000 €).
                                                            const partLigne = groupe.total > 0 ? (ligne.total / groupe.total) * 100 : 100 / groupe.lignes.length;
                                                            const articles = Array.isArray(ligne.brut.articles) ? ligne.brut.articles.filter(isRecord) : [];
                                                            const resume = [typeDeLigne(ligne.brut), typeof ligne.brut.spec === 'string' ? ligne.brut.spec : '']
                                                                .filter((texte) => texte !== '')
                                                                .join(' · ');

                                                            return (
                                                                <View key={ligne.id} style={separateur}>
                                                                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 10 }}>
                                                                        <Case
                                                                            pourcent={pourcentLigne}
                                                                            onPress={() => changerAvancement(ligne.id, estTermine(pourcentLigne) ? 0 : 100)}
                                                                        />

                                                                        {/* Un appui sur le texte ouvre la fiche de la ligne */}
                                                                        <Pressable
                                                                            onPress={() => basculerFiche(ligne.id)}
                                                                            accessibilityRole="button"
                                                                            accessibilityState={{ expanded: ficheOuverte }}
                                                                            style={{ flex: 1 }}
                                                                        >
                                                                            <ThemedText numberOfLines={1} style={{ fontSize: 14, lineHeight: 19, fontWeight: 500 }}>
                                                                                {ligne.tag !== '' ? ligne.tag : ligne.nom}
                                                                            </ThemedText>
                                                                            <ThemedText
                                                                                numberOfLines={1}
                                                                                style={[petit, chiffre, { color: confirmeId === ligne.id ? theme.success : theme.textSecondary }]}
                                                                                accessibilityLiveRegion="polite"
                                                                            >
                                                                                {confirmeId === ligne.id
                                                                                    ? 'Enregistré'
                                                                                    : [`${nombre(ligne.total)} €`, `${pourcentage(partLigne)} du groupe`, resume].filter((texte) => texte !== '').join(' · ')}
                                                                            </ThemedText>
                                                                        </Pressable>

                                                                        <ChampAvancement valeur={pourcentLigne} onChange={(valeur) => changerAvancement(ligne.id, valeur)} />
                                                                    </View>

                                                                    {/* Fiche de la ligne */}
                                                                    {ficheOuverte && (
                                                                        <View style={{ paddingLeft: 14 + 22 + 12, paddingRight: 14, paddingBottom: 12 }}>
                                                                            <ThemedText themeColor="textSecondary" style={[petit, chiffre, { paddingBottom: Spacing.one }]}>
                                                                                {ligne.tag !== '' ? `${ligne.nom} · ` : ''}
                                                                                {pourcentage(partLigne)} du groupe
                                                                                {' · '}{euros((ligne.total * pourcentLigne) / 100)} réalisés
                                                                            </ThemedText>
                                                                            <Chiffres source={ligne.brut} />

                                                                            {articles.map((article, rang) => (
                                                                                <ThemedText key={rang} themeColor="textSecondary" style={[petit, { paddingTop: Spacing.one }]}>
                                                                                    {[
                                                                                        `${nombre(montant(article.quantite), 2)} ${typeof article.unite === 'string' ? article.unite : ''}`.trim(),
                                                                                        typeof article.designation === 'string' ? article.designation : 'Article',
                                                                                        typeof article.tagPid === 'string' ? article.tagPid : '',
                                                                                        typeof article.note === 'string' ? article.note : '',
                                                                                    ].filter((texte) => texte !== '').join(' · ')}
                                                                                </ThemedText>
                                                                            ))}
                                                                        </View>
                                                                    )}
                                                                </View>
                                                            );
                                                        })}
                                                    </View>
                                                )}
                                            </View>
                                        );
                                    })}
                                </View>
                            ))}
                        </>
                    )}
                </View>
            </ScrollView>

            {/* Bouton flottant pour remonter en haut de la liste */}
            {remonterVisible && (
                <Pressable
                    onPress={() => defilement.current?.scrollTo({ y: 0, animated: true })}
                    accessibilityRole="button"
                    accessibilityLabel="Remonter en haut"
                    hitSlop={8}
                    style={({ pressed }) => ({
                        position: 'absolute',
                        right: 20,
                        bottom: insets.bottom + 20,
                        width: 48,
                        height: 48,
                        borderRadius: 24,
                        alignItems: 'center',
                        justifyContent: 'center',
                        backgroundColor: theme.accent,
                        opacity: pressed ? 0.75 : 1,
                        boxShadow: '0 4px 12px rgba(8, 20, 30, 0.25)',
                    })}
                >
                    {/* Flèche vers le haut : deux bords d'un carré tourné de 45° */}
                    <View
                        style={{
                            width: 13,
                            height: 13,
                            marginTop: 6,
                            borderTopWidth: 2.5,
                            borderLeftWidth: 2.5,
                            borderColor: theme.background,
                            transform: [{ rotate: '45deg' }],
                        }}
                    />
                </Pressable>
            )}

            {/* Fenêtre de confirmation de la suppression */}
            <Modal
                visible={suppressionOuverte}
                transparent
                animationType="fade"
                statusBarTranslucent
                onRequestClose={() => setSuppressionOuverte(false)}
            >
                {/* Un appui sur le fond sombre ferme la fenêtre sans rien supprimer */}
                <Pressable
                    onPress={() => setSuppressionOuverte(false)}
                    accessibilityLabel="Annuler la suppression"
                    style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: Spacing.four, backgroundColor: 'rgba(8, 20, 30, 0.5)' }}
                >
                    {/* Pressable vide de toute action : un appui sur la carte ne doit pas la fermer */}
                    <Pressable
                        accessibilityViewIsModal
                        style={{ width: '100%', maxWidth: 380, gap: Spacing.two, padding: Spacing.four, borderRadius: 16, backgroundColor: theme.background }}
                    >
                        <ThemedText accessibilityRole="header" style={{ fontSize: 18, lineHeight: 24, fontWeight: 700 }}>
                            Supprimer cette affaire ?
                        </ThemedText>
                        <ThemedText type="small" themeColor="textSecondary" style={{ fontWeight: 400 }}>
                            « {titre} » et tous les avancements saisis seront effacés de cet appareil. Cette action est définitive.
                        </ThemedText>

                        <View style={{ flexDirection: 'row', justifyContent: 'flex-end', gap: Spacing.two, paddingTop: Spacing.three }}>
                            <Pressable
                                onPress={() => setSuppressionOuverte(false)}
                                accessibilityRole="button"
                                style={({ pressed }) => [bouton, { paddingVertical: 10, paddingHorizontal: 18, borderColor: theme.border, opacity: pressed ? 0.6 : 1 }]}
                            >
                                <ThemedText style={texteBouton}>Annuler</ThemedText>
                            </Pressable>
                            <Pressable
                                onPress={supprimer}
                                accessibilityRole="button"
                                style={({ pressed }) => [bouton, { paddingVertical: 10, paddingHorizontal: 18, borderColor: theme.danger, backgroundColor: theme.danger, opacity: pressed ? 0.7 : 1 }]}
                            >
                                <ThemedText themeColor="background" style={texteBouton}>Supprimer</ThemedText>
                            </Pressable>
                        </View>
                    </Pressable>
                </Pressable>
            </Modal>
        </ThemedView>
    );
}
