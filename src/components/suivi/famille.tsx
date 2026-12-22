/** Une famille dans la liste : son titre et son avancement, puis ses groupes. */
import { Pressable, View } from 'react-native';

import { ThemedText } from '@/components/themed-text';
import { Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';
import type { Famille, Groupe } from '@/suivi/affaire';
import { calculer } from '@/suivi/calcul';
import { pourcentage } from '@/suivi/format';

import { Camembert, LegendeAvancement } from './camembert';
import { Explication } from './explication';
import { CarteGroupe } from './groupe';
import type { Partage } from './partage';
import { marge, petit, titreColonne } from './styles';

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
    const cle = `calcul/famille/${famille.nom}`;
    const calculOuvert = partage.ouverts[cle] === true;

    return (
        <View style={{ paddingBottom: Spacing.four }}>
            {/* Bandeau de la famille : il sépare bien une famille de la suivante */}
            <Pressable onPress={() => partage.basculer(cle)} accessibilityRole="button"
                accessibilityState={{ expanded: calculOuvert }}
                accessibilityLabel={`Famille ${famille.nom}, ${pourcentage(bilan.pourcent)} terminée, voir le calcul`}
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
                    <ThemedText themeColor="textSecondary" style={petit}>
                        {nombre} groupe{nombre > 1 ? 's' : ''}
                    </ThemedText>
                    <LegendeAvancement pourcent={bilan.pourcent} />
                    <ThemedText style={[petit, { color: theme.accent }]}>{calculOuvert ? 'Masquer le calcul' : 'Voir le calcul'}</ThemedText>
                </View>
                <Camembert pourcent={bilan.pourcent} taille={88} />
            </Pressable>
            {calculOuvert && <View style={[marge, { paddingTop: 8 }]}><Explication bilan={bilan} niveau="famille" /></View>}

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
