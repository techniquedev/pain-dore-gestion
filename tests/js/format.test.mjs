// Tests des formats d'affichage (node --test, sans dépendance).
// Les espaces sont vérifiés par leur point de code : U+202F entre les milliers,
// U+00A0 avant l'unité.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatFcfa, formatQuantity, formatUnits } from '../../resources/js/shared/format.ts';

const THIN = ' ';
const NBSP = ' ';

test('formatFcfa groupe les milliers avec une espace fine insécable et sépare FCFA par une espace insécable', () => {
    assert.equal(formatFcfa(418000), `418${THIN}000${NBSP}FCFA`);
    assert.equal(formatFcfa('1759900'), `1${THIN}759${THIN}900${NBSP}FCFA`);
    assert.equal(formatFcfa(999), `999${NBSP}FCFA`);
    assert.equal(formatFcfa(0), `0${NBSP}FCFA`);
    assert.equal(formatFcfa(-2500), `-2${THIN}500${NBSP}FCFA`);
    assert.equal(formatFcfa(12345678901234567890n), `12${THIN}345${THIN}678${THIN}901${THIN}234${THIN}567${THIN}890${NBSP}FCFA`);
});

test('formatFcfa refuse un montant non entier', () => {
    assert.throws(() => formatFcfa('12.5'));
});

test('formatQuantity et formatUnits : virgule décimale, espace insécable avant l unité', () => {
    assert.equal(formatQuantity('19.520', 'sacs'), `19,52${NBSP}sacs`);
    assert.equal(formatQuantity('1500.005'), `1${THIN}500,01`);
    assert.equal(formatUnits('1.5', 'sac', 'sacs'), `1,5${NBSP}sac`);
    assert.equal(formatUnits('2', 'sac', 'sacs'), `2${NBSP}sacs`);
});
