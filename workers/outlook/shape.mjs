// Descrive la forma di una risposta del calendario senza riportarne i contenuti.

const safeKey = (k) => (k.length > 40 || /[@\s=]/.test(k) || /\d{4,}/.test(k) ? '<chiave>' : k);
const looksLikeDate = (s) => /^\d{4}-?\d{2}-?\d{2}/.test(s);

// Tipo di un valore. Delle date mostra solo il formato (cifre sostituite da 9).
export function shape(v, depth = 0) {
  if (v === null) return 'null';
  if (Array.isArray(v)) return v.length ? [shape(v[0], depth + 1)] : [];
  if (typeof v === 'object') {
    if (depth > 2) return 'oggetto';
    return Object.fromEntries(Object.entries(v).map(([k, x]) => [safeKey(k), shape(x, depth + 1)]));
  }
  if (typeof v === 'string' && looksLikeDate(v)) return 'data ' + v.replace(/\d/g, '9');
  return typeof v;
}

// Cerca gli elenchi di oggetti che hanno oggetto e inizio, cioè eventi.
export function findEvents(node, path = '$', out = [], depth = 0) {
  if (depth > 12 || node === null || typeof node !== 'object') return out;
  if (Array.isArray(node)) {
    const hit = node.find((x) => x && typeof x === 'object'
      && Object.keys(x).some((k) => /^subject$/i.test(k))
      && Object.keys(x).some((k) => /^start$/i.test(k)));
    if (hit) {
      out.push({ path, count: node.length, fields: shape(hit) });
      return out;
    }
    node.forEach((x) => findEvents(x, path + '[]', out, depth + 1));
    return out;
  }
  for (const [k, x] of Object.entries(node)) findEvents(x, path + '.' + safeKey(k), out, depth + 1);
  return out;
}

// Indirizzo senza parametri e senza identificativi di casella o di evento.
export function safeUrl(raw) {
  const [, host = '?', path = ''] = /^https?:\/\/([^/?#]+)([^?#]*)/.exec(raw) || [];
  return host + path.split('/').map((p) => (/@|%40/.test(p) || p.length > 40 ? '<id>' : p)).join('/');
}
