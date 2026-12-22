/** Le cadre de l'écran : une page qui défile, avec le bouton pour remonter. */
import { type ComponentRef, type ReactNode, useRef, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { ThemedText } from '@/components/themed-text';
import { ThemedView } from '@/components/themed-view';
import { MaxContentWidth, Spacing } from '@/constants/theme';

import { BoutonRemonter } from './flottants';
import { marge } from './styles';

export function PageDefilante({ children }: { children: ReactNode }) {
    const insets = useSafeAreaInsets();

    // `defilement` permet de commander la liste (ici : la faire remonter tout en haut).
    const defilement = useRef<ComponentRef<typeof ScrollView>>(null);
    const [remonterVisible, setRemonterVisible] = useState(false);

    return (
        <ThemedView style={{ flex: 1 }}>
            <ScrollView
                ref={defilement}
                keyboardShouldPersistTaps="handled"
                scrollEventThrottle={32}
                // Le bouton « remonter » apparaît dès qu'on a défilé un peu.
                onScroll={(evenement) => setRemonterVisible(evenement.nativeEvent.contentOffset.y > 160)}
                contentContainerStyle={{ paddingTop: insets.top, paddingBottom: insets.bottom + Spacing.six + 48 }}
            >
                {/* Sur grand écran, le contenu reste centré et ne dépasse pas une largeur lisible. */}
                <View style={{ width: '100%', maxWidth: MaxContentWidth, alignSelf: 'center' }}>{children}</View>
            </ScrollView>

            {remonterVisible && <BoutonRemonter onPress={() => defilement.current?.scrollTo({ y: 0, animated: true })} />}
        </ThemedView>
    );
}

/** Message affiché quand il n'y a rien à montrer : un titre et une phrase. */
export function Message({ titre, texte }: { titre: string; texte: string }) {
    return (
        <View style={[marge, { paddingTop: Spacing.five, gap: Spacing.one }]}>
            <ThemedText style={{ fontSize: 16, lineHeight: 22, fontWeight: 600 }}>{titre}</ThemedText>
            <ThemedText type="small" themeColor="textSecondary" style={{ fontWeight: 400 }}>
                {texte}
            </ThemedText>
        </View>
    );
}
