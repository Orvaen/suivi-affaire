/** Petits éléments réutilisés dans l'écran de suivi : barre, case à cocher, champ de pourcentage, liste de chiffres. */
import { useState } from 'react';
import { Pressable, TextInput, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Chiffre } from '@/suivi/affaire';
import { estTermine } from '@/suivi/calcul';

/** Barre d'avancement : bleue, puis verte une fois à 100 %. */
export function Barre({ pourcent, epaisseur }: { pourcent: number; epaisseur: number }) {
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

/** Case à cocher : vide à 0 %, trait bleu en cours, verte cochée à 100 %. */
export function Case({ pourcent, onPress }: { pourcent: number; onPress: () => void }) {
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

/** Champ de saisie d'un pourcentage, de 0 à 100. */
export function ChampAvancement({ valeur, onChange }: { valeur: number; onChange: (valeur: number) => void }) {
    const theme = useTheme();
    // Texte en cours de frappe. null quand on ne tape pas : le champ montre alors la valeur enregistrée.
    const [saisie, setSaisie] = useState<string | null>(null);
    const [invalide, setInvalide] = useState(false);

    const texteValeur = valeur === 0 ? '' : String(valeur).replace('.', ',');

    const saisir = (nouveauTexte: string) => {
        setSaisie(nouveauTexte);

        // Champ vidé : l'avancement revient à 0.
        if (nouveauTexte.trim() === '') {
            setInvalide(false);
            onChange(0);
            return;
        }

        const nombreSaisi = Number(nouveauTexte.replace(',', '.'));
        const correct = Number.isFinite(nombreSaisi) && nombreSaisi >= 0 && nombreSaisi <= 100;
        setInvalide(!correct);
        if (correct) onChange(nombreSaisi);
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
                    outline: 'none',
                }}
            />
            <ThemedText type="small" themeColor="textSecondary" style={{ fontSize: 13 }}>%</ThemedText>
        </View>
    );
}

/** Liste de chiffres : le libellé à gauche, la valeur à droite. */
export function ListeChiffres({ chiffres }: { chiffres: Chiffre[] }) {
    return (
        <View>
            {chiffres.map((chiffre) => (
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
