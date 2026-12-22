/**
 * ÉCRAN DE SUIVI — le seul écran de l'application.
 *
 * Ce fichier fait trois choses, dans cet ordre :
 *   1. il retient les données (l'affaire, les avancements, les filtres) ;
 *   2. il définit les actions (importer, changer un avancement, supprimer) ;
 *   3. il empile les morceaux de l'écran, de haut en bas.
 *
 * Où trouver le reste :
 *   src/suivi/affaire.ts      lecture du fichier JSON  →  Affaire, Familles, Groupes, Lignes
 *   src/suivi/calcul.ts       le calcul des pourcentages (une seule fonction : calculer)
 *   src/components/suivi/     les morceaux de l'écran (en-tête, résumé, filtres, famille, groupe…)
 *   src/db/suivi.ts           l'enregistrement sur l'appareil
 */
import * as DocumentPicker from 'expo-document-picker';
import { useState } from 'react';
import { Alert } from 'react-native';

import { EnTete } from '@/components/suivi/entete';
import { SectionFamille } from '@/components/suivi/famille';
import { Filtres } from '@/components/suivi/filtres';
import { FenetreSuppression } from '@/components/suivi/flottants';
import { Message, PageDefilante } from '@/components/suivi/page';
import type { Partage } from '@/components/suivi/partage';
import { Resume } from '@/components/suivi/resume';
import { marge } from '@/components/suivi/styles';
import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { chargerAvancements, chargerImport, enregistrerAvancement, enregistrerImport, supprimerAffaire } from '@/db/suivi';
import { useEstPret } from '@/hooks/use-est-pret';
import { type Affaire, groupeContient, lireAffaire } from '@/suivi/affaire';
import { type Avancements, calculer } from '@/suivi/calcul';

export default function HomeScreen() {
    // Sur le web, on attend un instant avant de lire les données enregistrées (voir useEstPret).
    const pret = useEstPret();

    if (!pret) return <PageDefilante>{null}</PageDefilante>;
    return <Suivi />;
}

/** Relit ce qui a été enregistré la dernière fois. En cas d'erreur, on repart d'un écran vide. */
function relireLaBase(): { affaire: Affaire | null; avancements: Avancements } {
    try {
        return { affaire: lireAffaire(chargerImport()), avancements: chargerAvancements() };
    } catch (erreur) {
        console.error('Erreur lors de la lecture de la base :', erreur);
        return { affaire: null, avancements: {} };
    }
}

function Suivi() {
    // ---------- 1. Ce que l'écran retient ----------

    // L'affaire importée et les avancements saisis. Au lancement, on relit ceux de la dernière fois.
    const [depart] = useState(relireLaBase);
    const [affaire, setAffaire] = useState(depart.affaire);
    const [avancements, setAvancements] = useState(depart.avancements);

    // Ce qui est déplié à l'écran (groupes, fiches, chiffres) : { cle: true }.
    const [ouverts, setOuverts] = useState<Record<string, boolean>>({});

    // Les filtres : le texte recherché et la famille choisie (null = toutes).
    const [recherche, setRecherche] = useState('');
    const [familleChoisie, setFamilleChoisie] = useState<string | null>(null);

    // La ligne qu'on vient d'enregistrer : elle affiche « Enregistré » pendant 2 secondes.
    const [idEnregistre, setIdEnregistre] = useState<string | null>(null);

    const [suppressionOuverte, setSuppressionOuverte] = useState(false);

    // ---------- 2. Les actions ----------

    function basculer(cle: string) {
        setOuverts({ ...ouverts, [cle]: ouverts[cle] !== true });
    }

    async function importer() {
        try {
            const choix = await DocumentPicker.getDocumentAsync({ type: 'application/json', copyToCacheDirectory: true, multiple: false });
            if (choix.canceled) return;

            const fichier = choix.assets[0];
            if (!fichier.name.toLowerCase().endsWith('.json')) {
                Alert.alert('Fichier invalide', "Veuillez sélectionner un fichier avec l'extension .json.");
                return;
            }

            const reponse = await fetch(fichier.uri);
            const texte = await reponse.text();

            const nouvelleAffaire = lireAffaire(texte);
            if (nouvelleAffaire === null) {
                Alert.alert('JSON invalide', 'Le fichier sélectionné ne contient pas un JSON valide.');
                return;
            }

            enregistrerImport(texte);
            setAffaire(nouvelleAffaire);
            Alert.alert('Succès', `${fichier.name} a été importé.`);
        } catch (erreur) {
            console.error('Erreur lors de la sélection du fichier :', erreur);
            Alert.alert('Erreur', 'Impossible de sélectionner ou de lire le fichier.');
        }
    }

    function changerAvancement(idLigne: string, pourcent: number) {
        try {
            enregistrerAvancement(idLigne, pourcent);
            setAvancements({ ...avancements, [idLigne]: pourcent });

            // On affiche « Enregistré » sur la ligne, puis on l'efface 2 secondes plus tard.
            setIdEnregistre(idLigne);
            setTimeout(() => setIdEnregistre(null), 2000);
        } catch (erreur) {
            console.error("Erreur lors de l'enregistrement de l'avancement :", erreur);
            Alert.alert('Erreur', "L'avancement n'a pas pu être enregistré.");
        }
    }

    function supprimer() {
        try {
            supprimerAffaire();
            setAffaire(null);
            setAvancements({});
            setOuverts({});
            setRecherche('');
            setFamilleChoisie(null);
            setSuppressionOuverte(false);
        } catch (erreur) {
            console.error("Erreur lors de la suppression de l'affaire :", erreur);
            Alert.alert('Erreur', "L'affaire n'a pas pu être supprimée.");
        }
    }

    // ---------- 3. L'affichage ----------

    // La boîte prêtée aux composants de la liste (voir src/components/suivi/partage.ts).
    const partage: Partage = { avancements, changerAvancement, ouverts, basculer, idEnregistre };

    return (
        <>
            <PageDefilante>
                <EnTete affaire={affaire} onImporter={importer} onSupprimer={() => setSuppressionOuverte(true)} />

                {affaire === null && (
                    <Message titre="Aucune affaire chargée" texte="Importez un export JSON du chiffrage pour commencer le suivi." />
                )}

                {affaire !== null && affaire.groupes.length === 0 && (
                    <Message titre="Aucun groupe trouvé" texte="Le tableau « groupes » est absent ou vide dans ce fichier." />
                )}

                {affaire !== null && affaire.groupes.length > 0 && (
                    <>
                        <Resume affaire={affaire} partage={partage} />

                        <Filtres
                            familles={affaire.familles}
                            recherche={recherche}
                            onRecherche={setRecherche}
                            familleChoisie={familleChoisie}
                            onFamille={setFamilleChoisie}
                        />

                        <ListeDesFamilles affaire={affaire} recherche={recherche} familleChoisie={familleChoisie} partage={partage} />
                    </>
                )}
            </PageDefilante>

            <FenetreSuppression
                visible={suppressionOuverte}
                titre={affaire !== null ? affaire.titre : ''}
                onAnnuler={() => setSuppressionOuverte(false)}
                onSupprimer={supprimer}
            />
        </>
    );
}

/** La liste : une section par famille, en ne gardant que ce qui passe les filtres. */
function ListeDesFamilles({ affaire, recherche, familleChoisie, partage }: {
    affaire: Affaire;
    recherche: string;
    familleChoisie: string | null;
    partage: Partage;
}) {
    // Le prix de toute l'affaire sert à afficher la part de chaque groupe (« 7,5 % de l'affaire »).
    const prixAffaire = calculer(affaire.lignes, partage.avancements).prix;

    const sections = [];
    for (const famille of affaire.familles) {
        // Filtre 1 : la famille choisie.
        if (familleChoisie !== null && famille.nom !== familleChoisie) continue;

        // Filtre 2 : le texte recherché.
        const groupesAffiches = famille.groupes.filter((groupe) => groupeContient(groupe, recherche));
        if (groupesAffiches.length === 0) continue;

        sections.push(
            <SectionFamille key={famille.nom} famille={famille} groupesAffiches={groupesAffiches} prixAffaire={prixAffaire} partage={partage} />,
        );
    }

    if (sections.length === 0) {
        return (
            <ThemedText type="small" themeColor="textSecondary" style={[marge, { paddingVertical: Spacing.three, fontWeight: 400 }]}>
                Aucun groupe ne correspond à cette recherche.
            </ThemedText>
        );
    }
    return <>{sections}</>;
}
