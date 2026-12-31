/*
 * This file is part of the Austral Form Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * Constants of SHA-256 (FIPS 180-4).
 *
 * @type {Uint32Array}
 */
const K = new Uint32Array([
  0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
  0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
  0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
  0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
  0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
  0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
  0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
  0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
]);

/**
 * Longest text that fits in the single block of sha256().
 *
 * @type {number}
 */
const MAX_LENGTH = 55;

/**
 * Greatest number tried: over the greatest "max_number" of the server.
 *
 * @type {number}
 */
const MAX_NUMBER = 100000000;

const words = new Uint32Array(64);

/**
 * SHA-256 of a short ASCII text. Synchronous, and available without HTTPS: crypto.subtle is neither, and one promise by
 * number would take most of the time.
 *
 * @param {string} text - At most MAX_LENGTH characters.
 * @return {number[]} The eight words of the hash.
 */
function sha256(text) {
  const length = text.length;
  words.fill(0, 0, 16);
  for (let i = 0; i < length; i++) {
    words[i >> 2] |= text.charCodeAt(i) << (24 - (i & 3) * 8);
  }
  words[length >> 2] |= 0x80 << (24 - (length & 3) * 8);
  words[15] = length * 8;
  for (let i = 16; i < 64; i++) {
    const x = words[i - 15];
    const y = words[i - 2];
    const s0 = (x >>> 7 | x << 25) ^ (x >>> 18 | x << 14) ^ (x >>> 3);
    const s1 = (y >>> 17 | y << 15) ^ (y >>> 19 | y << 13) ^ (y >>> 10);
    words[i] = words[i - 16] + s0 + words[i - 7] + s1;
  }

  let a = 0x6a09e667, b = 0xbb67ae85, c = 0x3c6ef372, d = 0xa54ff53a;
  let e = 0x510e527f, f = 0x9b05688c, g = 0x1f83d9ab, h = 0x5be0cd19;
  for (let i = 0; i < 64; i++) {
    const s1 = (e >>> 6 | e << 26) ^ (e >>> 11 | e << 21) ^ (e >>> 25 | e << 7);
    const t1 = (h + s1 + (e & f ^ ~e & g) + K[i] + words[i]) | 0;
    const s0 = (a >>> 2 | a << 30) ^ (a >>> 13 | a << 19) ^ (a >>> 22 | a << 10);
    const t2 = (s0 + (a & b ^ a & c ^ b & c)) | 0;
    h = g;
    g = f;
    f = e;
    e = (d + t1) | 0;
    d = c;
    c = b;
    b = a;
    a = (t1 + t2) | 0;
  }

  return [
    (a + 0x6a09e667) >>> 0, (b + 0xbb67ae85) >>> 0, (c + 0x3c6ef372) >>> 0, (d + 0xa54ff53a) >>> 0,
    (e + 0x510e527f) >>> 0, (f + 0x9b05688c) >>> 0, (g + 0x1f83d9ab) >>> 0, (h + 0x5be0cd19) >>> 0
  ];
}

/**
 * Finds the number of a challenge: SHA-256(salt.number) is the hash.
 *
 * @param {string} salt
 * @param {string} hash - Hexadecimal.
 * @return {number|null} null when there is no such number.
 */
function solve(salt, hash) {
  const prefix = salt + ".";
  if (prefix.length + String(MAX_NUMBER).length > MAX_LENGTH) {
    return null;
  }
  const target = hash.match(/.{8}/g).map((word) => parseInt(word, 16));
  for (let number = 0; number <= MAX_NUMBER; number++) {
    const result = sha256(prefix + number);
    if (result[0] === target[0] && result.every((word, index) => word === target[index])) {
      return number;
    }
  }

  return null;
}

self.addEventListener("message", (event) => {
  self.postMessage(solve(event.data.salt, event.data.hash));
});
