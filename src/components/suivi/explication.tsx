/** Explications courtes, affichées seulement à la demande. */
import { View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { useTheme } from '@/hooks/use-theme';
import type { Ligne } from '@/suivi/affaire';
import type { Avancements, Bilan } from '@/suivi/calcul';
import { euros, pourcentage } from '@/suivi/format';

import { chiffre, petit } from './styles';

function Texte({ children }: { children: React.ReactNode }) {
    return <ThemedText themeColor="textSecondary" style={[petit, chiffre]}>{children}</ThemedText>;
}

export function Explication({ bilan, niveau = 'affaire' }: { bilan: Bilan; niveau?: 'affaire' | 'famille' | 'groupe' }) {
    const theme = useTheme();
    return (
        <View style={{ gap: 8, padding: 14, borderRadius: 12, backgroundColor: theme.backgroundElement }}>
            <ThemedText style={{ fontSize: 14, fontWeight: 700 }}>Comment c’est calculé ?</ThemedText>
            <Texte>Chaque ligne est une part du gâteau. Plus sa valeur est grande, plus sa part est grande. On utilise le total du chiffrage + le montage.</Texte>
            {bilan.prix === 0 ? (
                <Texte>La somme des valeurs est nulle : chaque ligne compte autant. On fait la moyenne de leurs avancements.</Texte>
            ) : (
                <>
                    <Texte>Valeur totale : {euros(bilan.prix)}</Texte>
                    <Texte>Valeur du travail fait : {euros(bilan.realise)}</Texte>
                    <Texte>On divise le travail fait par le total : {euros(bilan.realise)} ÷ {euros(bilan.prix)} × 100.</Texte>
                </>
            )}
            <ThemedText style={{ fontSize: 14, fontWeight: 700, color: theme.success }}>
                {pourcentage(bilan.pourcent)} {niveau === 'affaire' ? 'de l’affaire' : niveau === 'famille' ? 'de la famille' : 'du groupe'} terminé.
            </ThemedText>
            <Texte>Ces montants servent uniquement au calcul, ce ne sont pas des sommes facturées.</Texte>
        </View>
    );
}

export function ExplicationGroupe({ lignes, avancements, bilan }: { lignes: Ligne[]; avancements: Avancements; bilan: Bilan }) {
    return (
        <View style={{ paddingHorizontal: 14, paddingBottom: 12, gap: 6 }}>
            <Explication bilan={bilan} niveau="groupe" />
            <ThemedText style={{ fontSize: 14, fontWeight: 700 }}>Ce que chaque ligne ajoute au groupe</ThemedText>
            {lignes.filter((ligne) => (avancements[ligne.id] ?? 0) > 0).map((ligne) => {
                const avancement = avancements[ligne.id] ?? 0;
                const part = bilan.prix === 0 ? 100 / lignes.length : ligne.prix / bilan.prix * 100;
                return (
                    <Texte key={ligne.id}>
                        {ligne.repere || ligne.nom} : {pourcentage(avancement)} terminé → +{pourcentage(part * avancement / 100).replace(' %', '')} points
                    </Texte>
                );
            })}
            {lignes.every((ligne) => (avancements[ligne.id] ?? 0) === 0) && <Texte>Aucune ligne commencée.</Texte>}
        </View>
    );
}
