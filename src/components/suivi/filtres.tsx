/** Les filtres de la liste : le champ de recherche et une pastille par famille. */
import { Pressable, ScrollView, TextInput, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Famille } from '@/suivi/affaire';

import { marge } from './styles';

export function Filtres({ familles, recherche, onRecherche, familleChoisie, onFamille }: {
    familles: Famille[];
    recherche: string;
    onRecherche: (texte: string) => void;
    /** Nom de la famille choisie, ou null pour « Tous ». */
    familleChoisie: string | null;
    onFamille: (nom: string | null) => void;
}) {
    const theme = useTheme();

    return (
        <>
            <View style={marge}>
                <TextInput
                    value={recherche}
                    onChangeText={onRecherche}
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

            <ScrollView
                horizontal
                showsHorizontalScrollIndicator={false}
                keyboardShouldPersistTaps="handled"
                contentContainerStyle={[marge, { gap: Spacing.two, paddingVertical: Spacing.three }]}
            >
                <Pastille texte="Tous" choisie={familleChoisie === null} onPress={() => onFamille(null)} />
                {familles.map((famille) => (
                    <Pastille
                        key={famille.nom}
                        texte={famille.nom}
                        choisie={familleChoisie === famille.nom}
                        onPress={() => onFamille(famille.nom)}
                    />
                ))}
            </ScrollView>
        </>
    );
}

/** Une pastille arrondie : bleue quand elle est choisie. */
function Pastille({ texte, choisie, onPress }: { texte: string; choisie: boolean; onPress: () => void }) {
    const theme = useTheme();

    return (
        <Pressable
            onPress={onPress}
            accessibilityRole="tab"
            accessibilityState={{ selected: choisie }}
            style={{
                paddingVertical: 6,
                paddingHorizontal: 14,
                borderRadius: 999,
                backgroundColor: choisie ? theme.accent : theme.backgroundElement,
            }}
        >
            <ThemedText themeColor={choisie ? 'background' : 'textSecondary'} style={{ fontSize: 13, lineHeight: 18, fontWeight: choisie ? 600 : 500 }}>
                {texte}
            </ThemedText>
        </Pressable>
    );
}
