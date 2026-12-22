/** Un groupe dans la liste : sa rangée, puis ses lignes quand il est déplié. */
import { Pressable, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Groupe, Ligne } from '@/suivi/affaire';
import { calculer, estTermine } from '@/suivi/calcul';
import { euros, pourcentage } from '@/suivi/format';

import { Case, ChampAvancement, ListeChiffres } from './elements';
import { Camembert, LegendeAvancement } from './camembert';
import { ExplicationGroupe } from './explication';
import type { Partage } from './partage';
import { chiffre, petit, titreColonne } from './styles';

export function CarteGroupe({ groupe, prixAffaire, partage }: { groupe: Groupe; prixAffaire: number; partage: Partage }) {
    const theme = useTheme();
    const { avancements, ouverts, basculer } = partage;

    const bilan = calculer(groupe.lignes, avancements);
    const ouvert = ouverts[groupe.id] === true;
    const chiffresOuverts = ouverts[`chiffres/${groupe.id}`] === true;
    const calculOuvert = ouverts[`calcul/${groupe.id}`] === true;
    const lignesTerminees = groupe.lignes.filter((ligne) => estTermine(avancements[ligne.id] ?? 0)).length;

    return (
        <View style={{ marginHorizontal: 20, borderTopWidth: 1, borderTopColor: theme.border }}>
            {/* Rangée du groupe : un appui la déplie ou la replie */}
            <Pressable
                onPress={() => basculer(groupe.id)}
                accessibilityRole="button"
                accessibilityState={{ expanded: ouvert }}
                style={({ pressed }) => ({ gap: 6, paddingVertical: 14, opacity: pressed ? 0.6 : 1 })}
            >
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: Spacing.three }}>
                    <Camembert pourcent={bilan.pourcent} taille={88} />
                    <View style={{ flex: 1, gap: 4 }}>
                        <ThemedText style={{ fontSize: 15, lineHeight: 20, fontWeight: 700 }}>{groupe.nom}</ThemedText>
                        <LegendeAvancement pourcent={bilan.pourcent} />
                        <ThemedText themeColor="textSecondary" style={petit}>
                            {lignesTerminees}/{groupe.lignes.length} lignes terminées · {ouvert ? 'Replier' : 'Voir les lignes'}
                        </ThemedText>
                    </View>
                </View>
            </Pressable>

            {ouvert && (
                <View style={{ marginBottom: Spacing.three, borderRadius: 12, backgroundColor: theme.backgroundElement }}>
                    {/* Part du groupe dans l'affaire, et deux liens repliés par défaut : le calcul et les chiffres */}
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', columnGap: Spacing.three, rowGap: Spacing.one, paddingHorizontal: 14, paddingVertical: 10 }}>
                        <ThemedText themeColor="textSecondary" style={[petit, chiffre, { flexGrow: 1 }]}>
                            {prixAffaire === 0 ? 'Toutes les lignes de l’affaire comptent autant.' : `Ce groupe représente ${pourcentage(bilan.prix / prixAffaire * 100)} de la valeur de l’affaire`}
                        </ThemedText>
                        <Pressable
                            onPress={() => basculer(`calcul/${groupe.id}`)}
                            accessibilityRole="button"
                            accessibilityState={{ expanded: calculOuvert }}
                            hitSlop={8}
                        >
                            <ThemedText style={[petit, { fontWeight: 600, color: theme.accent }]}>
                                {calculOuvert ? 'Masquer le calcul' : 'Voir le calcul'}
                            </ThemedText>
                        </Pressable>
                        <Pressable
                            onPress={() => basculer(`chiffres/${groupe.id}`)}
                            accessibilityRole="button"
                            accessibilityState={{ expanded: chiffresOuverts }}
                            hitSlop={8}
                        >
                            <ThemedText style={[petit, { fontWeight: 600, color: theme.accent }]}>
                                {chiffresOuverts ? 'Masquer les chiffres' : 'Voir les chiffres'}
                            </ThemedText>
                        </Pressable>
                    </View>
                    {calculOuvert && <ExplicationGroupe lignes={groupe.lignes} avancements={avancements} bilan={bilan} />}
                    {chiffresOuverts && (
                        <View style={{ paddingHorizontal: 14, paddingBottom: 10 }}>
                            <ListeChiffres chiffres={groupe.chiffres} />
                            {groupe.statuts !== '' && (
                                <ThemedText themeColor="textSecondary" style={[petit, { paddingTop: Spacing.one }]}>
                                    {groupe.statuts}
                                </ThemedText>
                            )}
                        </View>
                    )}

                    {/* Titres des colonnes du tableau des lignes */}
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: 14, paddingTop: Spacing.one, paddingBottom: Spacing.one + Spacing.half }}>
                        <ThemedText themeColor="textSecondary" style={titreColonne}>LIGNE DU GROUPE</ThemedText>
                        <ThemedText themeColor="textSecondary" style={titreColonne}>AVANCEMENT</ThemedText>
                    </View>

                    {groupe.lignes.map((ligne) => (
                        <RangeeLigne
                            key={ligne.id}
                            ligne={ligne}
                            // Part de la ligne dans le groupe : son prix ÷ le prix du groupe.
                            part={bilan.prix !== 0 ? (ligne.prix / bilan.prix) * 100 : 100 / groupe.lignes.length}
                            prixGroupe={bilan.prix}
                            partage={partage}
                        />
                    ))}
                </View>
            )}
        </View>
    );
}

/** Une ligne du groupe : case à cocher, texte, champ de pourcentage. Un appui sur le texte ouvre sa fiche. */
function RangeeLigne({ ligne, part, prixGroupe, partage }: { ligne: Ligne; part: number; prixGroupe: number; partage: Partage }) {
    const theme = useTheme();
    const { avancements, changerAvancement, ouverts, basculer, idEnregistre } = partage;

    const pourcent = avancements[ligne.id] ?? 0;
    const ficheOuverte = ouverts[`fiche/${ligne.id}`] === true;
    const vientDEtreEnregistree = idEnregistre === ligne.id;

    return (
        <View style={{ borderTopWidth: 1, borderTopColor: theme.border }}>
            <View style={{ paddingHorizontal: 14, paddingVertical: 12, gap: 10 }}>
                <Pressable
                    onPress={() => basculer(`fiche/${ligne.id}`)}
                    accessibilityRole="button"
                    accessibilityState={{ expanded: ficheOuverte }}
                    accessibilityLabel={`${ligne.repere || ligne.nom}, ${pourcentage(pourcent)} terminée, voir le détail`}
                    style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}
                >
                    <Camembert pourcent={pourcent} taille={76} />
                    <View style={{ flex: 1, gap: 3 }}>
                        <ThemedText style={{ fontSize: 14, lineHeight: 19, fontWeight: 600 }}>
                            {ligne.repere || ligne.nom}
                        </ThemedText>
                        <ThemedText style={[petit, { color: theme.success }]}>{pourcentage(pourcent)} de cette ligne terminé</ThemedText>
                        <ThemedText themeColor="textSecondary" style={petit}>
                            Travail fait sur le groupe grâce à cette ligne : {pourcentage(part * pourcent / 100)}
                        </ThemedText>
                        <ThemedText style={[petit, { color: theme.accent }]}>
                            {ficheOuverte ? 'Masquer le détail' : 'Pourquoi ce chiffre ?'}
                        </ThemedText>
                    </View>
                </Pressable>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                    <Case pourcent={pourcent} onPress={() => changerAvancement(ligne.id, estTermine(pourcent) ? 0 : 100)} />
                    <View style={{ flex: 1 }}>
                        <ThemedText style={petit}>Combien as-tu terminé ?</ThemedText>
                        {vientDEtreEnregistree && <ThemedText accessibilityLiveRegion="polite" style={[petit, { color: theme.success }]}>Enregistré</ThemedText>}
                    </View>
                    <ChampAvancement valeur={pourcent} onChange={(valeur) => changerAvancement(ligne.id, valeur)} />
                </View>
            </View>

            {ficheOuverte && (
                <View style={{ paddingHorizontal: 14, paddingBottom: 12, gap: 8 }}>
                    <View style={{ borderRadius: 10, padding: 12, backgroundColor: theme.background, gap: 6 }}>
                        <ThemedText style={{ fontWeight: 700, fontSize: 14 }}>Pourquoi ces deux pourcentages ?</ThemedText>
                        <ThemedText style={petit}>Si tu termines toute cette ligne et rien d’autre, le groupe sera terminé à {pourcentage(part)}.</ThemedText>
                        <ThemedText style={petit}>Tu as terminé {pourcentage(pourcent)} de la ligne. Rien que cette ligne représente donc {pourcentage(part * pourcent / 100)} du groupe terminé.</ThemedText>
                        <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>
                            {prixGroupe === 0
                                ? 'Sans prix total, toutes les lignes comptent autant.'
                                : `Valeur de cette ligne : ${euros(ligne.prix)} ÷ valeur du groupe : ${euros(prixGroupe)} × 100 = ${pourcentage(part)}.`}
                        </ThemedText>
                        <ThemedText themeColor="textSecondary" style={petit}>La valeur utilisée est le total du chiffrage + le montage, pour donner plus d’importance au montage.</ThemedText>
                    </View>
                    <ListeChiffres chiffres={ligne.chiffres} />

                    {ligne.articles.map((article, rang) => (
                        <ThemedText key={rang} themeColor="textSecondary" style={[petit, { paddingTop: Spacing.one }]}>
                            {article}
                        </ThemedText>
                    ))}
                </View>
            )}
        </View>
    );
}
