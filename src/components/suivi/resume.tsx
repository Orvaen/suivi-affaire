/** L'avancement de toute l'affaire : anneau, compteurs et détails à la demande. */
import { Pressable, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import { type Affaire } from '@/suivi/affaire';
import { calculer, estTermine } from '@/suivi/calcul';

import { ListeChiffres } from './elements';
import { Camembert, LegendeAvancement } from './camembert';
import { Explication } from './explication';
import type { Partage } from './partage';
import { marge, petit } from './styles';

export function Resume({ affaire, partage }: { affaire: Affaire; partage: Partage }) {
    const theme = useTheme();

    // Avancement de l'affaire : on donne toutes ses lignes à `calculer`.
    const bilan = calculer(affaire.lignes, partage.avancements);

    // On compte les groupes terminés et ceux qui sont commencés sans être finis.
    let termines = 0;
    let enCours = 0;
    for (const groupe of affaire.groupes) {
        const pourcent = calculer(groupe.lignes, partage.avancements).pourcent;
        if (estTermine(pourcent)) termines += 1;
        else if (pourcent > 0) enCours += 1;
    }
    const aFaire = affaire.groupes.length - termines - enCours;

    const explicationOuverte = partage.ouverts['explication'] === true;
    const chiffresOuverts = partage.ouverts['chiffres/affaire'] === true;
    const lien = { fontSize: 13, lineHeight: 18, fontWeight: 600, color: theme.accent } as const;

    return (
        <View style={[marge, { gap: Spacing.two, paddingBottom: Spacing.four }]}>
            <ThemedText themeColor="textSecondary" style={{ fontSize: 11, lineHeight: 14, fontWeight: 700, letterSpacing: 1.4 }}>
                AVANCEMENT DE L&apos;AFFAIRE
            </ThemedText>
            <Pressable onPress={() => partage.basculer('explication')} accessibilityRole="button"
                accessibilityState={{ expanded: explicationOuverte }}
                accessibilityLabel={`Affaire, ${bilan.pourcent.toFixed(2)} % terminé, voir le calcul`}
                style={{ flexDirection: 'row', alignItems: 'center', gap: 16 }}>
                <Camembert pourcent={bilan.pourcent} taille={136} />
                <View style={{ flex: 1, gap: 8 }}>
                    <LegendeAvancement pourcent={bilan.pourcent} />
                    <ThemedText themeColor="textSecondary" style={petit}>Sur toute l’affaire</ThemedText>
                    <ThemedText style={lien}>{explicationOuverte ? 'Masquer le calcul' : 'Comment c’est calculé ?'}</ThemedText>
                </View>
            </Pressable>

            <View style={{ gap: Spacing.half, paddingTop: Spacing.half }}>
                <ThemedText themeColor="textSecondary" style={petit}>
                    Groupes : {termines} terminé{termines > 1 ? 's' : ''} · {enCours} en cours · {aFaire} à faire
                </ThemedText>
            </View>

            {/* Deux liens repliés par défaut : l'explication du calcul et les chiffres de l'affaire */}
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', columnGap: Spacing.four, rowGap: Spacing.one, paddingTop: Spacing.one }}>
                {affaire.chiffres.length > 0 && (
                    <Pressable
                        onPress={() => partage.basculer('chiffres/affaire')}
                        accessibilityRole="button"
                        accessibilityState={{ expanded: chiffresOuverts }}
                        hitSlop={8}
                    >
                        <ThemedText style={lien}>{chiffresOuverts ? 'Masquer les chiffres' : 'Voir les chiffres'}</ThemedText>
                    </Pressable>
                )}
            </View>

            {explicationOuverte && <Explication bilan={bilan} />}
            {chiffresOuverts && <ListeChiffres chiffres={affaire.chiffres} />}
        </View>
    );
}
