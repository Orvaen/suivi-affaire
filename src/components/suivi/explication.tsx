/** Explications du calcul affichées dans l'application, avec les vrais chiffres. */
import { View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { useTheme } from '@/hooks/use-theme';
import { EXPLICATION_DU_PRIX, type Ligne } from '@/suivi/affaire';
import type { Avancements, Bilan } from '@/suivi/calcul';
import { euros, pourcentage } from '@/suivi/format';

import { chiffre, petit } from './styles';

/** Une étape numérotée : un titre en gras, puis son contenu. */
function Etape({ titre, children }: { titre: string; children: React.ReactNode }) {
    return (
        <View style={{ gap: 2 }}>
            <ThemedText style={[petit, { fontWeight: 600 }]}>{titre}</ThemedText>
            {children}
        </View>
    );
}

/** Texte d'explication, en gris. */
function Texte({ children }: { children: React.ReactNode }) {
    return <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>{children}</ThemedText>;
}

/** Bloc « Comment c'est calculé ? » de l'affaire : la méthode, étape par étape. */
export function Explication({ bilan }: { bilan: Bilan }) {
    const theme = useTheme();

    return (
        <View style={{ gap: 10, padding: 14, borderRadius: 12, backgroundColor: theme.backgroundElement }}>
            <Etape titre="1. Chaque ligne a une valeur : son prix + son montage">
                <Texte>{EXPLICATION_DU_PRIX}</Texte>
            </Etape>
            <Etape titre="2. On calcule ce qui est fait sur chaque ligne">
                <Texte>Valeur de la ligne × son avancement ÷ 100.</Texte>
                <Texte>Exemple : 50 % sur une ligne qui compte pour 10 000 € → 10 000 × 50 ÷ 100 = 5 000 € réalisés.</Texte>
            </Etape>
            <Etape titre="3. On additionne les euros réalisés de toutes les lignes">
                <Texte>Pour cette affaire : {euros(bilan.realise)} réalisés.</Texte>
            </Etape>
            <Etape titre="4. On divise par la valeur totale de l’affaire">
                <Texte>{euros(bilan.realise)} ÷ {euros(bilan.prix)} × 100 = {pourcentage(bilan.pourcent)}</Texte>
            </Etape>
            <Texte>
                Une ligne chère fait donc avancer plus qu’une petite. Pour le détail ligne par ligne, dépliez un groupe puis touchez « Voir le calcul ».
            </Texte>
        </View>
    );
}

/** Détail du calcul d'un groupe : ce que chaque ligne apporte, le total, puis la division. */
export function ExplicationGroupe({ lignes, avancements, bilan }: { lignes: Ligne[]; avancements: Avancements; bilan: Bilan }) {
    const commencees = lignes.filter((ligne) => (avancements[ligne.id] ?? 0) > 0);
    const nombreAZero = lignes.length - commencees.length;

    return (
        <View style={{ gap: 10, paddingHorizontal: 14, paddingBottom: 12 }}>
            <Etape titre="1. Ce qui est fait sur chaque ligne : (prix + montage) × avancement ÷ 100">
                {commencees.map((ligne) => {
                    const avancement = avancements[ligne.id] ?? 0;
                    return (
                        <Texte key={ligne.id}>
                            {ligne.repere !== '' ? ligne.repere : ligne.nom} : {euros(ligne.prix)} × {pourcentage(avancement)} = {euros((ligne.prix * avancement) / 100)}
                        </Texte>
                    );
                })}
                {nombreAZero > 0 && (
                    <Texte>
                        {nombreAZero} ligne{nombreAZero > 1 ? 's' : ''} à 0 % : 0 €
                    </Texte>
                )}
            </Etape>
            <Etape titre="2. On additionne">
                <Texte>{euros(bilan.realise)} réalisés dans ce groupe.</Texte>
            </Etape>
            <Etape titre="3. On divise par la valeur totale du groupe">
                <Texte>{euros(bilan.realise)} ÷ {euros(bilan.prix)} × 100 = {pourcentage(bilan.pourcent)}</Texte>
            </Etape>
        </View>
    );
}
