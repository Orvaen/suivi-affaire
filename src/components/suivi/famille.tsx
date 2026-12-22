/** Une famille dans la liste : son titre et son avancement, puis ses groupes. */
import { View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Famille, Groupe } from '@/suivi/affaire';
import { calculer } from '@/suivi/calcul';
import { euros, pourcentage } from '@/suivi/format';

import { CarteGroupe } from './groupe';
import type { Partage } from './partage';
import { chiffre, marge, petit, titreColonne } from './styles';

export function SectionFamille({ famille, groupesAffiches, prixAffaire, partage }: {
    famille: Famille;
    /** Les groupes de la famille qui passent les filtres. */
    groupesAffiches: Groupe[];
    prixAffaire: number;
    partage: Partage;
}) {
    const theme = useTheme();

    // Le bilan porte sur toute la famille, même si la recherche cache certains groupes.
    const bilan = calculer(famille.lignes, partage.avancements);
    const nombre = famille.groupes.length;

    return (
        <View style={{ paddingBottom: Spacing.four }}>
            {/* Bandeau de la famille : il sépare bien une famille de la suivante */}
            <View
                style={{
                    flexDirection: 'row',
                    alignItems: 'center',
                    gap: Spacing.three,
                    marginHorizontal: 20,
                    paddingHorizontal: 14,
                    paddingVertical: 10,
                    borderRadius: 12,
                    backgroundColor: theme.backgroundElement,
                }}
            >
                <View style={{ flex: 1 }}>
                    <ThemedText style={{ fontSize: 13, lineHeight: 18, fontWeight: 700, letterSpacing: 1, color: theme.accent }}>
                        FAMILLE {famille.nom}
                    </ThemedText>
                    <ThemedText themeColor="textSecondary" numberOfLines={1} style={[petit, chiffre]}>
                        {nombre} groupe{nombre > 1 ? 's' : ''} · {euros(bilan.realise)} réalisés sur {euros(bilan.prix)}
                    </ThemedText>
                </View>
                <ThemedText style={[chiffre, { fontSize: 15, lineHeight: 20, fontWeight: 700 }]}>
                    {pourcentage(bilan.pourcent)}
                </ThemedText>
            </View>

            {/* Titres des colonnes du tableau des groupes */}
            <View style={[marge, { flexDirection: 'row', justifyContent: 'space-between', paddingTop: Spacing.three, paddingBottom: Spacing.one }]}>
                <ThemedText themeColor="textSecondary" style={titreColonne}>GROUPE</ThemedText>
                <ThemedText themeColor="textSecondary" style={titreColonne}>AVANCEMENT</ThemedText>
            </View>

            {groupesAffiches.map((groupe) => (
                <CarteGroupe key={groupe.id} groupe={groupe} prixAffaire={prixAffaire} partage={partage} />
            ))}
        </View>
    );
}
