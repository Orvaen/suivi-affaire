# Traiter le JSON EITC Chiffrage

Ce guide explique comment lire l’export JSON et éviter les accès TypeScript non vérifiés.

## 1. Comprendre `format`

Dans ton JSON, `format` est le nom de la propriété et `eitc-chiffrage/affaire` est sa valeur :

```json
{
  "format": "eitc-chiffrage/affaire",
  "version": 1
}
```

Donc `eitc-chiffrage/affaire` n’est pas une clé de données à parcourir : c’est un identifiant qui décrit le format de l’export. Une fois la racine du JSON vérifiée, on peut lire les métadonnées ainsi :

```ts
const exportData = data as Record<string, unknown>;
const format = exportData.format;
const version = exportData.version;
```

Les affaires et groupes doivent être lus depuis les autres propriétés réellement présentes dans le fichier. Ne déduis pas leur emplacement à partir de la valeur de `format` : inspecte la structure après import.

## 2. Repérer puis afficher `groupes[]`

Dans l’extrait partagé précédemment, le tableau contient des groupes et chaque groupe possède `nom`, `poste`, `total` et `lignes[]`. Selon l’export complet, le tableau peut être directement à la racine (`data`) ou dans une propriété comme `affaire.groupes`. Vérifie la structure réelle :

```ts
const racine: unknown = JSON.parse(text);
// Après avoir vérifié que la racine est un objet :
const exportData = racine as Record<string, unknown>;
const affaire = exportData.affaire as Record<string, unknown> | undefined;
const groupes = Array.isArray(exportData.groupes)
  ? exportData.groupes
  : Array.isArray(affaire?.groupes)
    ? affaire.groupes
    : [];
```

Une fois `groupes` identifié comme tableau, affiche une carte par groupe avec `map` :

```tsx
{groupes.map((item, index) => {
  if (typeof item !== 'object' || item === null) return null;
  const groupe = item as Record<string, unknown>;

  return (
    <View key={String(groupe.id ?? index)}>
      <Text>{String(groupe.nom ?? 'Groupe sans nom')}</Text>
      <Text>{String(groupe.poste ?? '—')}</Text>
      <Text>{montant(groupe.total).toLocaleString('fr-FR')} €</Text>
    </View>
  );
})}
```

Pour afficher les lignes à l’intérieur d’un groupe, vérifie que `groupe.lignes` est bien un tableau, puis fais un second `map` dessus. C’est le principe des tableaux imbriqués : `groupes[]` contient les groupes, et `groupe.lignes[]` contient les lignes de chaque groupe.

## 3. Parser sans contourner TypeScript

`JSON.parse()` retourne une valeur non validée. La stocker comme `unknown` oblige à vérifier sa forme avant de l’utiliser :

```ts
const data: unknown = JSON.parse(text);

if (typeof data !== 'object' || data === null || Array.isArray(data)) {
  throw new Error('Le JSON doit être un objet.');
}

const exportData = data as Record<string, unknown>;
if (exportData.format !== 'eitc-chiffrage/affaire') {
  throw new Error('Ce fichier n’est pas un export EITC Chiffrage.');
}
```

L’assertion `Record<string, unknown>` ne valide pas les valeurs ; elle sert seulement à lire les clés après le contrôle que la racine est un objet. Vérifie ensuite chaque champ utilisé.

## 4. Vérifier les montants avant de les additionner

N’additionne que des nombres finis. Cette petite fonction donne `0` quand un montant est absent ou mal formé :

```ts
function montant(value: unknown): number {
  return typeof value === 'number' && Number.isFinite(value) ? value : 0;
}
```

Pour un tableau d’affaires dont chaque élément a un champ `total` :

```ts
const totalAffaires = affaire.reduce((somme, item) => {
  if (typeof item !== 'object' || item === null) return somme;
  return somme + montant((item as Record<string, unknown>).total);
}, 0);
```

Pour afficher le résultat en euros :

```ts
const affichage = totalAffaires.toLocaleString('fr-FR', {
  style: 'currency',
  currency: 'EUR',
});
```

## 5. Compter les affaires et groupes

Une fois le tableau des affaires identifié, compte ses éléments. Pour les groupes déjà extraits ci-dessus, le nombre de groupes est simplement :

```ts
const nombreGroupes = groupes.length;
```

Ne confonds pas le nombre de groupes avec le nombre de lignes (`lignes`) ou d’articles (`articles`) à l’intérieur de ces groupes.

## 6. Règle pratique

1. Lire le fichier en texte.
2. Faire `JSON.parse` et garder le résultat en `unknown`.
3. Vérifier que `format` vaut `eitc-chiffrage/affaire`, puis trouver le tableau `groupes[]` dans la vraie structure.
4. Afficher les groupes avec `map`, et les lignes avec un second `map` si nécessaire.
5. Vérifier les champs avant de les afficher ou les additionner.

La structure complète de l’export n’est pas encore confirmée. Si les groupes se trouvent ailleurs que dans `exportData.groupes` ou `exportData.affaire.groupes`, adapte uniquement le chemin d’accès à partir d’un extrait réel.
