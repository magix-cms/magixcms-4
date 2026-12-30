/**
 * MagixQrCode.js
 * Générateur de QR Code ISO/IEC 18004 (Niveau M, Versions 1 à 12) en Vanilla JS pur (SVG).
 * Licence GPLv3 - Copyright (C) 2008 - 2026 Gerits Aurelien (Magix CMS)
 */
class MagixQrCode {
    // [ecPerBlock, g1Blocks, g1DataCW, g2Blocks, g2DataCW] pour le niveau M
    static EC_M_TABLE = [
        null,
        [10, 1, 16, 0, 0],  // V1  (21x21)
        [16, 1, 28, 0, 0],  // V2  (25x25)
        [26, 1, 44, 0, 0],  // V3  (29x29)
        [18, 2, 32, 0, 0],  // V4  (33x33)
        [24, 2, 43, 0, 0],  // V5  (37x37)
        [16, 4, 27, 0, 0],  // V6  (41x41)
        [18, 4, 31, 0, 0],  // V7  (45x45)
        [22, 2, 38, 2, 39], // V8  (49x49)
        [22, 3, 36, 2, 37], // V9  (53x53)
        [26, 4, 43, 1, 44], // V10 (57x57)
        [30, 1, 50, 4, 51], // V11 (61x61)
        [22, 6, 36, 2, 37]  // V12 (65x65)
    ];

    static ALIGNMENT_POS = [
        null,
        [],
        [6, 18],
        [6, 22],
        [6, 26],
        [6, 30],
        [6, 34],
        [6, 22, 38],
        [6, 24, 42],
        [6, 26, 46],
        [6, 28, 50],
        [6, 30, 54],
        [6, 32, 58]
    ];

    static initGalois() {
        if (this._gfExp) return;
        this._gfExp = new Uint8Array(512);
        this._gfLog = new Uint8Array(256);
        let x = 1;
        for (let i = 0; i < 255; i++) {
            this._gfExp[i] = x;
            this._gfLog[x] = i;
            x <<= 1;
            if (x & 0x100) x ^= 0x11d;
        }
        for (let i = 255; i < 512; i++) {
            this._gfExp[i] = this._gfExp[i - 255];
        }
    }

    static gfMul(a, b) {
        if (a === 0 || b === 0) return 0;
        return this._gfExp[this._gfLog[a] + this._gfLog[b]];
    }

    static rsEncode(data, ecCount) {
        this.initGalois();
        let gen = [1];
        for (let i = 0; i < ecCount; i++) {
            const next = new Array(gen.length + 1).fill(0);
            const factor = this._gfExp[i];
            for (let j = 0; j < gen.length; j++) {
                next[j] ^= gen[j];
                next[j + 1] ^= this.gfMul(gen[j], factor);
            }
            gen = next;
        }

        const res = new Uint8Array(data.length + ecCount);
        res.set(data);
        for (let i = 0; i < data.length; i++) {
            const coef = res[i];
            if (coef !== 0) {
                for (let j = 0; j < gen.length; j++) {
                    res[i + j] ^= this.gfMul(gen[j], coef);
                }
            }
        }
        return res.slice(data.length);
    }

    static computeFormatBits(mask) {
        // Niveau M = 00 -> (0 << 3) | mask
        const data = mask & 7;
        let rem = data << 10;
        for (let i = 14; i >= 10; i--) {
            if ((rem >> i) & 1) rem ^= 0x537 << (i - 10);
        }
        return ((data << 10) | rem) ^ 0x5412;
    }

    static computeVersionBits(version) {
        let rem = version << 12;
        for (let i = 17; i >= 12; i--) {
            if ((rem >> i) & 1) rem ^= 0x1f25 << (i - 12);
        }
        return (version << 12) | rem;
    }

    static encodeData(bytes) {
        let version = 0;
        let totalDataCW = 0;
        for (let v = 1; v < this.EC_M_TABLE.length; v++) {
            const [, g1, d1, g2, d2] = this.EC_M_TABLE[v];
            const capCW = g1 * d1 + g2 * d2;
            const countBits = v <= 9 ? 8 : 16;
            if (4 + countBits + bytes.length * 8 <= capCW * 8) {
                version = v;
                totalDataCW = capCW;
                break;
            }
        }
        if (version === 0) {
            throw new Error('Contenu trop long pour le générateur QR Code (max 287 octets).');
        }

        const bits = [];
        const pushBits = (val, len) => {
            for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1);
        };

        // Mode Byte (0100) + longueur + octets UTF-8
        pushBits(0b0100, 4);
        pushBits(bytes.length, version <= 9 ? 8 : 16);
        for (let i = 0; i < bytes.length; i++) pushBits(bytes[i], 8);

        // Terminateur (jusqu'à 4 zéros) + alignement octet
        const totalBits = totalDataCW * 8;
        const term = Math.min(4, totalBits - bits.length);
        for (let i = 0; i < term; i++) bits.push(0);
        while (bits.length % 8 !== 0) bits.push(0);

        const dataCW = [];
        for (let i = 0; i < bits.length; i += 8) {
            let b = 0;
            for (let j = 0; j < 8; j++) b = (b << 1) | bits[i + j];
            dataCW.push(b);
        }

        const padBytes = [0xec, 0x11];
        let padIdx = 0;
        while (dataCW.length < totalDataCW) {
            dataCW.push(padBytes[padIdx % 2]);
            padIdx++;
        }

        // Découpage en blocs + encodage Reed-Solomon + entrelacement
        const [ecPerBlock, g1, d1, g2, d2] = this.EC_M_TABLE[version];
        const blocks = [];
        const ecBlocks = [];
        let offset = 0;

        for (let i = 0; i < g1; i++) {
            const slice = dataCW.slice(offset, offset + d1);
            offset += d1;
            blocks.push(slice);
            ecBlocks.push(this.rsEncode(slice, ecPerBlock));
        }
        for (let i = 0; i < g2; i++) {
            const slice = dataCW.slice(offset, offset + d2);
            offset += d2;
            blocks.push(slice);
            ecBlocks.push(this.rsEncode(slice, ecPerBlock));
        }

        const codewords = [];
        const maxDataLen = Math.max(d1, d2);
        for (let i = 0; i < maxDataLen; i++) {
            for (let b = 0; b < blocks.length; b++) {
                if (i < blocks[b].length) codewords.push(blocks[b][i]);
            }
        }
        for (let i = 0; i < ecPerBlock; i++) {
            for (let b = 0; b < ecBlocks.length; b++) {
                codewords.push(ecBlocks[b][i]);
            }
        }

        return { version, codewords };
    }

    static buildMatrix(text) {
        const bytes = new TextEncoder().encode(text);
        const { version, codewords } = this.encodeData(bytes);
        const size = 17 + 4 * version;

        const base = Array.from({ length: size }, () => new Uint8Array(size));
        const isFunc = Array.from({ length: size }, () => new Uint8Array(size));

        const setFunc = (r, c, dark) => {
            if (r >= 0 && r < size && c >= 0 && c < size) {
                base[r][c] = dark ? 1 : 0;
                isFunc[r][c] = 1;
            }
        };

        // 1. Motifs de repérage (3 coins) + séparateurs blancs
        const drawFinder = (r0, c0) => {
            for (let dr = -1; dr <= 7; dr++) {
                for (let dc = -1; dc <= 7; dc++) {
                    const inside = dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6;
                    const dark = inside && (
                        dr === 0 || dr === 6 || dc === 0 || dc === 6 ||
                        (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4)
                    );
                    setFunc(r0 + dr, c0 + dc, dark);
                }
            }
        };
        drawFinder(0, 0);
        drawFinder(0, size - 7);
        drawFinder(size - 7, 0);

        // 2. Motifs de synchronisation (timing patterns)
        for (let i = 8; i < size - 8; i++) {
            setFunc(6, i, i % 2 === 0);
            setFunc(i, 6, i % 2 === 0);
        }

        // 3. Motifs d'alignement
        const pos = this.ALIGNMENT_POS[version];
        for (let i = 0; i < pos.length; i++) {
            for (let j = 0; j < pos.length; j++) {
                const cr = pos[i];
                const cc = pos[j];
                if ((cr <= 8 && cc <= 8) || (cr <= 8 && cc >= size - 9) || (cr >= size - 9 && cc <= 8)) {
                    continue;
                }
                for (let dr = -2; dr <= 2; dr++) {
                    for (let dc = -2; dc <= 2; dc++) {
                        setFunc(cr + dr, cc + dc, Math.max(Math.abs(dr), Math.abs(dc)) !== 1);
                    }
                }
            }
        }

        // 4. Réservation format + module sombre fixe
        for (let i = 0; i <= 8; i++) {
            if (!isFunc[8][i]) setFunc(8, i, false);
            if (!isFunc[i][8]) setFunc(i, 8, false);
        }
        for (let i = size - 8; i < size; i++) {
            setFunc(8, i, false);
            setFunc(i, 8, false);
        }
        setFunc(size - 8, 8, true);

        // 5. Information de version (V >= 7)
        if (version >= 7) {
            const verBits = this.computeVersionBits(version);
            for (let i = 0; i < 18; i++) {
                const dark = ((verBits >> i) & 1) === 1;
                const a = Math.floor(i / 3);
                const b = size - 11 + (i % 3);
                setFunc(a, b, dark);
                setFunc(b, a, dark);
            }
        }

        // 6. Placement des bits de données en zigzag
        let bitIdx = 0;
        const totalBits = codewords.length * 8;
        let col = size - 1;
        let dir = -1;
        while (col > 0) {
            if (col === 6) col--;
            for (let step = 0; step < size; step++) {
                const r = dir === -1 ? (size - 1 - step) : step;
                for (let dx = 0; dx < 2; dx++) {
                    const c = col - dx;
                    if (!isFunc[r][c]) {
                        let bit = 0;
                        if (bitIdx < totalBits) {
                            bit = (codewords[bitIdx >> 3] >> (7 - (bitIdx & 7))) & 1;
                            bitIdx++;
                        }
                        base[r][c] = bit;
                    }
                }
            }
            col -= 2;
            dir = -dir;
        }

        // 7. Sélection du meilleur masque (0..7)
        let bestMatrix = null;
        let bestPenalty = Infinity;

        for (let mask = 0; mask < 8; mask++) {
            const m = base.map(row => new Uint8Array(row));
            for (let r = 0; r < size; r++) {
                for (let c = 0; c < size; c++) {
                    if (!isFunc[r][c] && this.maskCondition(mask, r, c)) {
                        m[r][c] ^= 1;
                    }
                }
            }
            this.applyFormatBits(m, size, this.computeFormatBits(mask));
            const penalty = this.computePenalty(m, size);
            if (penalty < bestPenalty) {
                bestPenalty = penalty;
                bestMatrix = m;
            }
        }

        return bestMatrix;
    }

    static maskCondition(mask, r, c) {
        switch (mask) {
            case 0: return (r + c) % 2 === 0;
            case 1: return r % 2 === 0;
            case 2: return c % 3 === 0;
            case 3: return (r + c) % 3 === 0;
            case 4: return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
            case 5: return ((r * c) % 2) + ((r * c) % 3) === 0;
            case 6: return (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
            case 7: return (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
            default: return false;
        }
    }

    static applyFormatBits(m, size, fmt) {
        const bit = (k) => (fmt >> k) & 1;

        // Copie 1 (autour du repère haut-gauche)
        const tlCoords = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]
        ];
        for (let i = 0; i < 15; i++) {
            const [r, c] = tlCoords[i];
            m[r][c] = bit(14 - i);
        }

        // Copie 2 (bas-gauche et haut-droite)
        for (let i = 0; i < 7; i++) {
            m[size - 1 - i][8] = bit(14 - i);
        }
        for (let i = 0; i < 8; i++) {
            m[8][size - 8 + i] = bit(7 - i);
        }
    }

    static computePenalty(m, size) {
        let penalty = 0;
        let darkCount = 0;

        // N1 : suites horizontales et verticales >= 5
        for (let r = 0; r < size; r++) {
            let runH = 1;
            let runV = 1;
            for (let c = 0; c < size; c++) {
                if (m[r][c]) darkCount++;
                if (c > 0) {
                    if (m[r][c] === m[r][c - 1]) {
                        runH++;
                    } else {
                        if (runH >= 5) penalty += 3 + (runH - 5);
                        runH = 1;
                    }
                    if (m[c][r] === m[c - 1][r]) {
                        runV++;
                    } else {
                        if (runV >= 5) penalty += 3 + (runV - 5);
                        runV = 1;
                    }
                }
            }
            if (runH >= 5) penalty += 3 + (runH - 5);
            if (runV >= 5) penalty += 3 + (runV - 5);
        }

        // N2 : blocs 2x2 de même couleur
        for (let r = 0; r < size - 1; r++) {
            for (let c = 0; c < size - 1; c++) {
                const v = m[r][c];
                if (v === m[r][c + 1] && v === m[r + 1][c] && v === m[r + 1][c + 1]) {
                    penalty += 3;
                }
            }
        }

        // N3 : motifs ressemblant au repère
        const p1 = '10111010000';
        const p2 = '00001011101';
        for (let r = 0; r < size; r++) {
            let rowStr = '';
            let colStr = '';
            for (let c = 0; c < size; c++) {
                rowStr += m[r][c];
                colStr += m[c][r];
            }
            if (rowStr.includes(p1) || rowStr.includes(p2)) penalty += 40;
            if (colStr.includes(p1) || colStr.includes(p2)) penalty += 40;
        }

        // N4 : équilibre sombre/clair
        const ratio = (darkCount * 100) / (size * size);
        const k = Math.floor(Math.abs(ratio - 50) / 5);
        penalty += k * 10;

        return penalty;
    }

    /**
     * Génère une chaîne SVG prête à être injectée dans le DOM.
     */
    static toSvg(text, pixelSize = 200, quietZone = 4) {
        const matrix = this.buildMatrix(text);
        const size = matrix.length;
        const total = size + quietZone * 2;
        const pathParts = [];

        for (let r = 0; r < size; r++) {
            for (let c = 0; c < size; c++) {
                if (matrix[r][c]) {
                    pathParts.push(`M${c + quietZone},${r + quietZone}h1v1h-1z`);
                }
            }
        }

        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${total} ${total}" width="${pixelSize}" height="${pixelSize}" shape-rendering="crispEdges" role="img" aria-label="QR Code 2FA">`
            + `<rect width="${total}" height="${total}" fill="#ffffff"/>`
            + `<path d="${pathParts.join('')}" fill="#000000"/>`
            + `</svg>`;
    }
}
