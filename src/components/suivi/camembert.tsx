import { View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { useTheme } from '@/hooks/use-theme';
import { pourcentage } from '@/suivi/format';

/** Deux demi-disques rotatifs, sans bibliothèque ni connexion réseau.
 * L'anneau est purement visuel : le calcul métier reste dans suivi/calcul.ts.
 */
export function Camembert({ pourcent, taille = 88 }: { pourcent: number; taille?: number }) {
    const theme = useTheme();
    const valeur = Number.isFinite(pourcent) ? Math.min(100, Math.max(0, pourcent)) : 0;
    const rayon = taille / 2;
    const centre = taille * 0.76;
    const police = taille >= 100 ? 24 : taille >= 80 ? 15 : 12;

    return (
        <View style={{ width: taille, height: taille, borderRadius: rayon, overflow: 'hidden', backgroundColor: theme.backgroundSelected, alignItems: 'center', justifyContent: 'center', flexShrink: 0 }}
            accessibilityLabel={`${pourcentage(pourcent)} terminé`}>
            {([true, false] as const).map((droite) => {
                const angle = Math.min(180, Math.max(0, valeur * 3.6 - (droite ? 0 : 180)));
                if (angle === 0) return null;
                return (
                    <View key={String(droite)} style={{ position: 'absolute', top: 0, left: droite ? rayon : 0, width: rayon, height: taille, overflow: 'hidden' }}>
                        <View style={{ position: 'absolute', top: 0, left: droite ? -rayon : 0, width: taille, height: taille, transform: [{ rotate: `${angle - 180}deg` }] }}>
                            <View style={{ position: 'absolute', top: 0, left: droite ? rayon : 0, width: rayon, height: taille, backgroundColor: theme.success,
                                borderTopRightRadius: droite ? rayon : 0, borderBottomRightRadius: droite ? rayon : 0,
                                borderTopLeftRadius: droite ? 0 : rayon, borderBottomLeftRadius: droite ? 0 : rayon }} />
                        </View>
                    </View>
                );
            })}
            <View style={{ width: centre, height: centre, borderRadius: centre / 2, backgroundColor: theme.background, alignItems: 'center', justifyContent: 'center' }}>
                <ThemedText adjustsFontSizeToFit numberOfLines={1} style={{ maxWidth: centre - 4, fontSize: police, lineHeight: police + 4, fontWeight: 700, fontVariant: ['tabular-nums'] }}>
                    {pourcentage(pourcent)}
                </ThemedText>
            </View>
        </View>
    );
}

/** Même légende à chaque niveau : le vert est fait, le gris reste à faire. */
export function LegendeAvancement({ pourcent }: { pourcent: number }) {
    const theme = useTheme();
    return (
        <View style={{ gap: 5, flexShrink: 1 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                <View style={{ width: 10, height: 10, borderRadius: 3, backgroundColor: theme.success }} />
                <ThemedText style={{ fontSize: 13, lineHeight: 18, fontWeight: 600 }}>{pourcentage(pourcent)} terminé</ThemedText>
            </View>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                <View style={{ width: 10, height: 10, borderRadius: 3, backgroundColor: theme.backgroundSelected, borderWidth: 1, borderColor: theme.border }} />
                <ThemedText themeColor="textSecondary" style={{ fontSize: 13, lineHeight: 18 }}>{pourcentage(100 - pourcent)} à faire</ThemedText>
            </View>
        </View>
    );
}
