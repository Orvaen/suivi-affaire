# Styles du texte

Le projet utilise React Native et un composant commun `ThemedText`. Les classes Tailwind ne s’appliquent pas directement : on passe les styles via `StyleSheet` ou la prop `style`.

## Où modifier le style global

Ouvre `src/components/themed-text.tsx` et ajuste `styles.default` pour le texte courant. Le composant prend déjà sa couleur dans le thème (`text`), sauf si `themeColor` est précisé.

```tsx
const styles = StyleSheet.create({
  default: {
    fontSize: 16,
    lineHeight: 24,
    fontWeight: '400',
    marginBottom: 24,
  },
  // autres variantes : title, subtitle, small, etc.
});
```

## Équivalence avec les classes demandées

| Classe | Équivalent React Native | Note |
| --- | --- | --- |
| `text-inherit` | Laisser la couleur du thème héritée par `ThemedText` | `ThemedText` utilise déjà `theme.text` par défaut. |
| `font-normal` | `fontWeight: '400'` | Poids normal. |
| `text-base` | `fontSize: 16` | En React Native, la taille numérique est en unités logiques (dp). |
| `[&_strong]:wrap-break-word` | Pas d’équivalent direct dans `StyleSheet` | React Native ne propose pas de sélecteur descendant CSS. Pour distinguer un texte en gras, utilise un `ThemedText` imbriqué avec `fontWeight: '700'`. Le retour à la ligne se fait normalement dans le texte. |
| `mb-[1.5ch]` | Approximation : `marginBottom: 24` | `ch` dépend de la police; React Native n’accepte pas directement cette unité. Ajuste la valeur selon le rendu voulu. |

## Style ponctuel

Pour ne modifier qu’un texte, garde le style global intact et passe `style` au composant :

```tsx
<ThemedText style={{ fontSize: 16, fontWeight: '400', marginBottom: 24 }}>
  Texte courant
</ThemedText>
```

Pour un segment en gras, imbrique un autre `ThemedText` :

```tsx
<ThemedText>
  Texte normal <ThemedText style={{ fontWeight: '700' }}>important</ThemedText>
</ThemedText>
```
