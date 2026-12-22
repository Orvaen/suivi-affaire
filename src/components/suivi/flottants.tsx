/** Ce qui s'affiche par-dessus l'écran : le bouton pour remonter et la fenêtre de suppression. */
import { Modal, Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';

import { bouton, texteBouton } from './styles';

/** Rond bleu en bas à droite, avec une flèche vers le haut. */
export function BoutonRemonter({ onPress }: { onPress: () => void }) {
    const theme = useTheme();
    const insets = useSafeAreaInsets();

    return (
        <Pressable
            onPress={onPress}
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
            {/* La flèche : deux bords d'un carré tourné de 45° */}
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
    );
}

/** Fenêtre « Supprimer cette affaire ? » avec les boutons Annuler et Supprimer. */
export function FenetreSuppression({ visible, titre, onAnnuler, onSupprimer }: {
    visible: boolean;
    titre: string;
    onAnnuler: () => void;
    onSupprimer: () => void;
}) {
    const theme = useTheme();

    return (
        <Modal visible={visible} transparent animationType="fade" statusBarTranslucent onRequestClose={onAnnuler}>
            {/* Un appui sur le fond sombre ferme la fenêtre sans rien supprimer */}
            <Pressable
                onPress={onAnnuler}
                accessibilityLabel="Annuler la suppression"
                style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: Spacing.four, backgroundColor: 'rgba(8, 20, 30, 0.5)' }}
            >
                {/* Pressable sans action : un appui sur la carte ne doit pas la fermer */}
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
                            onPress={onAnnuler}
                            accessibilityRole="button"
                            style={({ pressed }) => [bouton, { paddingVertical: 10, paddingHorizontal: 18, borderColor: theme.border, opacity: pressed ? 0.6 : 1 }]}
                        >
                            <ThemedText style={texteBouton}>Annuler</ThemedText>
                        </Pressable>
                        <Pressable
                            onPress={onSupprimer}
                            accessibilityRole="button"
                            style={({ pressed }) => [bouton, { paddingVertical: 10, paddingHorizontal: 18, borderColor: theme.danger, backgroundColor: theme.danger, opacity: pressed ? 0.7 : 1 }]}
                        >
                            <ThemedText themeColor="background" style={texteBouton}>Supprimer</ThemedText>
                        </Pressable>
                    </View>
                </Pressable>
            </Pressable>
        </Modal>
    );
}
