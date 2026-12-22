import { test } from 'node:test';
import assert from 'node:assert/strict';
import { calculer } from '../src/suivi/calcul.ts';

// Données entièrement fictives, aucune affaire client.
const ligne = (id, prix) => ({ id, prix });

test('10 % d’une ligne qui représente un quart du groupe = 2,5 % du groupe', () => {
    const lignes = [ligne('a', 200), ligne('b', 600)];
    const bilan = calculer(lignes, { a: 10 });
    assert.equal(bilan.prix, 800);
    assert.equal(bilan.realise, 20);
    assert.equal(bilan.pourcent, 2.5);
});

test('la même règle s’applique aux quatre niveaux du suivi', () => {
    const a = ligne('a', 200);
    const groupe = [a, ligne('b', 600)];
    const famille = [...groupe, ligne('c', 200)];
    const affaire = [...famille, ligne('d', 1000)];
    const avancements = { a: 50 };
    assert.deepEqual([[a], groupe, famille, affaire].map((lignes) => calculer(lignes, avancements).pourcent), [50, 12.5, 10, 5]);
});

test('0 %, 100 % et moyenne simple sans prix', () => {
    const lignes = [ligne('a', 0), ligne('b', 0)];
    assert.equal(calculer(lignes, {}).pourcent, 0);
    assert.equal(calculer(lignes, { a: 100 }).pourcent, 50);
    assert.equal(calculer(lignes, { a: 100, b: 100 }).pourcent, 100);
    assert.equal(calculer([], {}).pourcent, 0);
});
