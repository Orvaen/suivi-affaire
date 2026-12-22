/** Le haut de l'écran : la marque, les boutons Supprimer et Importer, le nom de l'affaire. */
import { Pressable, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Affaire } from '@/suivi/affaire';

import { bouton, marge, petit, texteBouton } from './styles';

export function EnTete({ affaire, onImporter, onSupprimer }: {
    affaire: Affaire | null;
    onImporter: () => void;
    onSupprimer: () => void;
}) {
    const theme = useTheme();

    return (
        <View style={[marge, { gap: Spacing.two, paddingTop: Spacing.three, paddingBottom: Spacing.four }]}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: Spacing.two }}>
                <ThemedText style={{ flex: 1, fontSize: 11, lineHeight: 14, fontWeight: 700, letterSpacing: 1.4, color: theme.accent }}>
                    IDEM-EAU · ORGON
                </ThemedText>

                {/* On ne peut supprimer que s'il y a une affaire. */}
                {affaire !== null && (
                    <Pressable
                        onPress={onSupprimer}
                        accessibilityRole="button"
                        accessibilityLabel="Supprimer l'affaire"
                        hitSlop={8}
                        style={({ pressed }) => [bouton, { borderColor: theme.border, opacity: pressed ? 0.6 : 1 }]}
                    >
                        <ThemedText style={[texteBouton, { color: theme.danger }]}>Supprimer</ThemedText>
                    </Pressable>
                )}
                <Pressable
                    onPress={onImporter}
                    accessibilityRole="button"
                    hitSlop={8}
                    style={({ pressed }) => [bouton, { borderColor: theme.border, opacity: pressed ? 0.6 : 1 }]}
                >
                    <ThemedText style={[texteBouton, { color: theme.accent }]}>Importer</ThemedText>
                </Pressable>
            </View>

            <View style={{ gap: Spacing.half }}>
                <ThemedText numberOfLines={2} style={{ fontSize: 22, lineHeight: 28, fontWeight: 700 }}>
                    {affaire !== null ? affaire.titre : 'Suivi affaire'}
                </ThemedText>
                {affaire !== null && affaire.sousTitre !== '' && (
                    <ThemedText themeColor="textSecondary" numberOfLines={1} style={petit}>
                        {affaire.sousTitre}
                    </ThemedText>
                )}
            </View>
        </View>
    );
}
