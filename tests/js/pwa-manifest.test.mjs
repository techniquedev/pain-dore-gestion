// Manifeste de la PWA et icônes (le manifeste servi est généré par le build : voir tests/Feature/PwaTest.php).
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { manifest } from '../../resources/pwa/manifest.js';

const root = new URL('../../', import.meta.url);

/** Largeur et hauteur d'un PNG (bloc IHDR). */
function pngSize(file) {
    const bytes = readFileSync(new URL(`public${file}`, root));
    assert.equal(bytes.toString('ascii', 1, 4), 'PNG', `${file} n'est pas un PNG`);

    return [bytes.readUInt32BE(16), bytes.readUInt32BE(20)];
}

test('manifeste conforme au cahier (nom, démarrage, affichage, couleurs)', () => {
    assert.equal(manifest.name, 'Le Pain Doré — Gestion');
    assert.equal(manifest.short_name, 'Pain Doré');
    assert.equal(manifest.lang, 'fr');
    assert.equal(manifest.display, 'standalone');
    assert.equal(manifest.start_url, '/dashboard');
    assert.equal(manifest.scope, '/');
    assert.equal(manifest.theme_color, '#122238');
    assert.equal(manifest.background_color, '#FFFFFF');
    assert.equal(manifest.orientation, 'any');
});

test('icônes 192, 512 et maskable 512 présentes et aux bonnes dimensions', () => {
    const wanted = [
        ['192x192', 'any'],
        ['512x512', 'any'],
        ['512x512', 'maskable'],
    ];
    for (const [sizes, purpose] of wanted) {
        const icon = manifest.icons.find((i) => i.sizes === sizes && i.purpose === purpose);
        assert.ok(icon, `icône ${sizes} ${purpose} absente`);
        assert.equal(icon.type, 'image/png');
        const [w, h] = pngSize(icon.src);
        assert.equal(`${w}x${h}`, sizes, icon.src);
    }
    assert.deepEqual(pngSize('/apple-touch-icon-180x180.png'), [180, 180]);
    assert.ok(existsSync(new URL('public/favicon.ico', root)));
    assert.ok(existsSync(new URL('public/favicon.svg', root)));
});

test('captures d’écran « wide » et « narrow » présentes et aux bonnes dimensions', () => {
    for (const [formFactor, sizes] of [
        ['wide', '1280x800'],
        ['narrow', '750x1334'],
    ]) {
        const shot = manifest.screenshots.find((s) => s.form_factor === formFactor);
        assert.ok(shot, `capture ${formFactor} absente`);
        assert.equal(shot.sizes, sizes);
        assert.equal(shot.type, 'image/png');
        assert.equal(pngSize(shot.src).join('x'), sizes, shot.src);
    }
});

test('la page Blade déclare le manifeste, la couleur du thème et l’icône Apple', () => {
    const blade = readFileSync(new URL('resources/views/app.blade.php', root), 'utf8');
    assert.match(blade, /<link rel="manifest" href="\/manifest\.webmanifest">/);
    assert.match(blade, /<meta name="theme-color" content="#122238">/);
    assert.match(blade, /<link rel="apple-touch-icon" href="\/apple-touch-icon-180x180\.png">/);
});

test('page hors connexion en français, autonome (aucune ressource externe)', () => {
    const html = readFileSync(new URL('public/offline.html', root), 'utf8');
    assert.match(html, /<html lang="fr">/);
    assert.match(html, /hors connexion/i);
    assert.doesNotMatch(html, /https?:\/\//);
});
