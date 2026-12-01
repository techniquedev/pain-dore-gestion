// Génère les icônes de la PWA à partir de resources/pwa/logo.svg (fichiers commités dans public/).
// Usage : npm run pwa:icons
import { Buffer } from 'node:buffer';
import { readFileSync, writeFileSync } from 'node:fs';
import sharp from 'sharp';

const NAVY = '#122238';
const svg = readFileSync('resources/pwa/logo.svg', 'utf8');
const ear = svg.match(/<g id="epi"[\s\S]*<\/g>\s*(?=<\/svg>)/)[0];

/** Épi seul, réduit d'un facteur `scale` autour du centre, sur un fond plein ou arrondi. */
function compose({ scale, rounded }) {
    const offset = (512 * (1 - scale)) / 2;
    const background = rounded ? `<rect width="512" height="512" rx="112" fill="${NAVY}"/>` : `<rect width="512" height="512" fill="${NAVY}"/>`;

    return Buffer.from(
        `<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 512 512">${background}<g transform="translate(${offset} ${offset}) scale(${scale})">${ear}</g></svg>`,
    );
}

const any = compose({ scale: 0.9, rounded: true });
// Icône « maskable » : fond plein, épi dans la zone sûre (cercle de 80 % du côté).
const maskable = compose({ scale: 0.72, rounded: false });

const png = (source, size) => sharp(source, { density: 300 }).resize(size, size).png({ compressionLevel: 9 }).toBuffer();

writeFileSync('public/pwa-192x192.png', await png(any, 192));
writeFileSync('public/pwa-512x512.png', await png(any, 512));
writeFileSync('public/maskable-icon-512x512.png', await png(maskable, 512));
// iOS arrondit lui-même les coins : fond plein.
writeFileSync('public/apple-touch-icon-180x180.png', await png(compose({ scale: 0.8, rounded: false }), 180));
writeFileSync('public/favicon.svg', any);

// favicon.ico : conteneur ICO avec une image PNG 48 × 48 (format accepté par tous les navigateurs actuels).
const ico48 = await png(any, 48);
const header = Buffer.alloc(22);
header.writeUInt16LE(0, 0); // réservé
header.writeUInt16LE(1, 2); // type : icône
header.writeUInt16LE(1, 4); // une image
header.writeUInt8(48, 6); // largeur
header.writeUInt8(48, 7); // hauteur
header.writeUInt8(0, 8); // palette
header.writeUInt8(0, 9); // réservé
header.writeUInt16LE(1, 10); // plans
header.writeUInt16LE(32, 12); // bits par pixel
header.writeUInt32LE(ico48.length, 14); // taille des données
header.writeUInt32LE(22, 18); // position des données
writeFileSync('public/favicon.ico', Buffer.concat([header, ico48]));

console.log('Icônes générées dans public/.');
