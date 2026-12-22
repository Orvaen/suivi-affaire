/** Un groupe dans la liste : sa rangée, puis ses lignes quand il est déplié. */
import { Pressable, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Groupe, Ligne } from '@/suivi/affaire';
import { calculer, estTermine } from '@/suivi/calcul';
import { euros, pourcentage } from '@/suivi/format';

import { Barre, Case, ChampAvancement, ListeChiffres } from './elements';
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
                    <ThemedText numberOfLines={1} style={{ flex: 1, fontSize: 15, lineHeight: 20, fontWeight: 600 }}>
                        {groupe.nom}
                    </ThemedText>
                    <ThemedText style={[chiffre, { fontSize: 15, lineHeight: 20, fontWeight: 600 }, estTermine(bilan.pourcent) && { color: theme.success }]}>
                        {pourcentage(bilan.pourcent)}
                    </ThemedText>
                </View>
                <Barre pourcent={bilan.pourcent} epaisseur={4} />
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: Spacing.three }}>
                    <ThemedText themeColor="textSecondary" style={petit}>
                        {lignesTerminees}/{groupe.lignes.length} ligne{groupe.lignes.length > 1 ? 's' : ''} terminée{lignesTerminees > 1 ? 's' : ''} · {ouvert ? 'replier' : 'voir'}
                    </ThemedText>
                    <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>{euros(bilan.prix)}</ThemedText>
                </View>
            </Pressable>

            {ouvert && (
                <View style={{ marginBottom: Spacing.three, borderRadius: 12, backgroundColor: theme.backgroundElement }}>
                    {/* Part du groupe dans l'affaire, et deux liens repliés par défaut : le calcul et les chiffres */}
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', columnGap: Spacing.three, rowGap: Spacing.one, paddingHorizontal: 14, paddingVertical: 10 }}>
                        <ThemedText themeColor="textSecondary" style={[petit, chiffre, { flexGrow: 1 }]}>
                            Ce groupe pèse {pourcentage(prixAffaire > 0 ? (bilan.prix / prixAffaire) * 100 : 0)} de l&apos;affaire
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
                            part={bilan.prix > 0 ? (ligne.prix / bilan.prix) * 100 : 100 / groupe.lignes.length}
                            partage={partage}
                        />
                    ))}
                </View>
            )}
        </View>
    );
}

/** Une ligne du groupe : case à cocher, texte, champ de pourcentage. Un appui sur le texte ouvre sa fiche. */
function RangeeLigne({ ligne, part, partage }: { ligne: Ligne; part: number; partage: Partage }) {
    const theme = useTheme();
    const { avancements, changerAvancement, ouverts, basculer, idEnregistre } = partage;

    const pourcent = avancements[ligne.id] ?? 0;
    const ficheOuverte = ouverts[`fiche/${ligne.id}`] === true;
    const vientDEtreEnregistree = idEnregistre === ligne.id;

    return (
        <View style={{ borderTopWidth: 1, borderTopColor: theme.border }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 10 }}>
                {/* Un appui sur la case bascule entre 100 % et 0 % */}
                <Case pourcent={pourcent} onPress={() => changerAvancement(ligne.id, estTermine(pourcent) ? 0 : 100)} />

                <Pressable
                    onPress={() => basculer(`fiche/${ligne.id}`)}
                    accessibilityRole="button"
                    accessibilityState={{ expanded: ficheOuverte }}
                    style={{ flex: 1 }}
                >
                    <ThemedText numberOfLines={1} style={{ fontSize: 14, lineHeight: 19, fontWeight: 500 }}>
                        {ligne.repere !== '' ? ligne.repere : ligne.nom}
                    </ThemedText>
                    <ThemedText
                        numberOfLines={1}
                        style={[petit, chiffre, { color: vientDEtreEnregistree ? theme.success : theme.textSecondary }]}
                        accessibilityLiveRegion="polite"
                    >
                        {vientDEtreEnregistree
                            ? 'Enregistré'
                            : [euros(ligne.prix), `pèse ${pourcentage(part)} du groupe`, ligne.resume].filter((texte) => texte !== '').join(' · ')}
                    </ThemedText>
                </Pressable>

                <ChampAvancement valeur={pourcent} onChange={(valeur) => changerAvancement(ligne.id, valeur)} />
            </View>

            {/* Fiche de la ligne */}
            {ficheOuverte && (
                <View style={{ paddingLeft: 14 + 22 + 12, paddingRight: 14, paddingBottom: 12 }}>
                    <ThemedText themeColor="textSecondary" style={[petit, chiffre, { paddingBottom: Spacing.one }]}>
                        {ligne.repere !== '' ? `${ligne.nom} · ` : ''}
                        Cette ligne pèse {pourcentage(part)} du groupe
                    </ThemedText>
                    <ThemedText themeColor="textSecondary" style={[petit, chiffre, { paddingBottom: Spacing.one }]}>
                        Fait : {euros(ligne.prix)} × {pourcentage(pourcent)} = {euros((ligne.prix * pourcent) / 100)} réalisés
                    </ThemedText>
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
