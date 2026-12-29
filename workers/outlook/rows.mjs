// Riduce gli eventi di Outlook sul web ai soli campi che la dashboard usa (niente testo né partecipanti).
export function toRows(items) {
  return items.filter((e) => e.Start).map((e) => ({
    uid: e.UID || e.ItemId?.Id || '',
    title: e.Subject || '',
    start: e.Start,
    end: e.End || '',
    allDay: Boolean(e.IsAllDayEvent),
    cancelled: Boolean(e.IsCancelled),
    location: e.Location?.DisplayName || '',
    meta: {
      meeting: Boolean(e.IsMeeting),
      mine: Boolean(e.IsOrganizer),
      organizer: e.Organizer?.Mailbox?.Name || '',
      importance: e.Importance || '',
      response: e.ResponseType || '',
      busy: e.FreeBusyType || '',
    },
  }));
}

// Sposta l'intervallo di date nella richiesta della pagina, lasciando invariato il resto.
export function withRange(payload, from, to) {
  let hits = 0;
  const set = (name, value, text) => text.replace(new RegExp(`("${name}"\\s*:\\s*")\\d{4}-\\d{2}-\\d{2}`), (_, a) => (hits++, a + value));
  const out = set('RangeEnd', to, set('RangeStart', from, payload));
  if (hits !== 2) throw new Error('La richiesta di Outlook non ha l\'intervallo di date atteso.');
  return out;
}
