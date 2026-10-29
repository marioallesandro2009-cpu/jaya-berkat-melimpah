// Runs the Apps Script printed in docs/google-sheet-leads.md against an in-memory fake of Sheets, Drive and Mail:
// secret check, no double rows, formula-safe cells, order by No, the optional mail, and revoking Share access.
//   npm run test:appsscript
import fs from 'node:fs';
import vm from 'node:vm';

const md = fs.readFileSync('docs/google-sheet-leads.md', 'utf8');
const code = md.match(/```javascript\n([\s\S]*?)```/)[1];
new vm.Script(code);   // syntax

// --- fake Google services ---
let grid = [];            // rows of values
const wrapped = [];
const sheet = {
  getLastRow: () => grid.length,
  getLastColumn: () => Math.max(0, ...grid.map((r) => r.length)),
  setFrozenRows() {},
  getRange(r, c, nr = 1, nc = 1) {
    return {
      setValues(vals) { vals.forEach((row, i) => { grid[r - 1 + i] = grid[r - 1 + i] || []; row.forEach((v, j) => { grid[r - 1 + i][c - 1 + j] = v; }); }); return this; },
      getValues: () => Array.from({ length: nr }, (_, i) => Array.from({ length: nc }, (_, j) => (grid[r - 1 + i] || [])[c - 1 + j] ?? '')),
      setFontWeight() { return this; }, setBackground() { return this; }, setFontColor() { return this; },
      setWrap() { wrapped.push([r, c]); return this; },
      sort({ column, ascending }) { const part = grid.slice(r - 1, r - 1 + nr); part.sort((a, b) => (a[column - 1] - b[column - 1]) * (ascending ? 1 : -1)); part.forEach((row, i) => { grid[r - 1 + i] = row; }); return this; },
    };
  },
};
const mails = [];
let shareList = { editors: ['boss@jbm.test', 'fired@jbm.test'], commenters: ['c@jbm.test'], viewers: ['v@jbm.test'] };
const user = (e) => ({ getEmail: () => e });
const file = {
  getOwner: () => user('owner@jbm.test'),
  getEditors: () => shareList.editors.map(user), getCommenters: () => shareList.commenters.map(user), getViewers: () => shareList.viewers.map(user),
  removeEditor: (e) => { shareList.editors = shareList.editors.filter((x) => x !== e); },
  removeCommenter: (e) => { shareList.commenters = shareList.commenters.filter((x) => x !== e); },
  removeViewer: (e) => { shareList.viewers = shareList.viewers.filter((x) => x !== e); },
};
let locked = false;
const ctx = {
  SpreadsheetApp: { getActiveSpreadsheet: () => ({ getSheetByName: () => sheet, insertSheet: () => sheet, getId: () => 'FILEID' }) },
  DriveApp: { getFileById: () => file },
  MailApp: { sendEmail: (m) => mails.push(m) },
  LockService: { getScriptLock: () => ({ tryLock: () => !locked, releaseLock() {} }) },
  ContentService: { MimeType: { JSON: 'json' }, createTextOutput: (t) => ({ t, setMimeType() { return this; } }) },
  JSON, String, Math,
};
vm.createContext(ctx);
vm.runInContext(code, ctx);
const call = (body) => JSON.parse(vm.runInContext('doPost', ctx)({ postData: { contents: typeof body === 'string' ? body : JSON.stringify(body) } }).t);

const SECRET = 'GANTI-DENGAN-KATA-SANDI-ACAK-YANG-PANJANG';
const headers = ['No', 'ID', 'Diterima (WIB)', 'Nama', 'Email', 'Telepon', 'Perusahaan', 'Negara', 'Produk', 'Ikan lain', 'Volume', 'Pesan', 'Bahasa'];
const lead = (no, id, extra = {}) => ({ secret: SECRET, action: 'append', id, no, headers, values: [no, id, '2026-10-29 10:00', 'Ann', 'a@b.test', '+62 878', 'PT X', 'Japan', 'Grouper', '', '', 'Halo', 'EN'].map((v, i) => (extra[i] !== undefined ? extra[i] : v)) });

const fails = [];
const eq = (name, a, b) => { if (JSON.stringify(a) !== JSON.stringify(b)) fails.push(`${name}: got ${JSON.stringify(a)} expected ${JSON.stringify(b)}`); else console.log('ok  ', name); };

eq('wrong secret refused', call({ ...lead(1, 10), secret: 'nope' }), { ok: false, error: 'forbidden' });
eq('garbage body refused', call('not json'), { ok: false, error: 'bad request' });
eq('no secret refused', call({ action: 'append' }), { ok: false, error: 'forbidden' });
eq('nothing written so far', grid.length, 0);

eq('first lead ok', call(lead(1, 10)), { ok: true });
eq('header row is written first', grid[0], headers);
eq('first lead is row 2 with No 1', [grid[1][0], grid[1][1]], [1, 10]);

// a column added later: the title row grows, the old rows stay
call({ ...lead(9, 99), headers: [...headers, 'Catatan custom'], values: [...lead(9, 99).values, 'Size 500 g'] });
eq('a new column extends the title row', grid[0], [...headers, 'Catatan custom']);
eq('the new lead has its note in the new column', grid[grid.length - 1][13], 'Size 500 g');
grid.splice(grid.length - 1, 1);
grid[0] = grid[0].slice(0, 13);

eq('duplicate ID is skipped', call(lead(1, 10)), { ok: true, duplicate: true });
eq('no second row for the duplicate', grid.length, 2);

call(lead(3, 12)); call(lead(2, 11));
eq('rows are sorted by No (1, 2, 3) however they arrived', grid.slice(1).map((r) => r[0]), [1, 2, 3]);

call(lead(4, 13, { 3: '=1+1', 6: '+cmd|calc', 11: '@SUM(A1)', 7: '-2+3' }));
eq('text starting with = + @ - is stored as text with a leading apostrophe', [grid[4][3], grid[4][6], grid[4][11], grid[4][7]], ["'=1+1", "'+cmd|calc", "'@SUM(A1)", "'-2+3"]);
eq('numbers stay numbers', [typeof grid[4][0], typeof grid[4][1]], ['number', 'number']);
eq('plain text is untouched', grid[4][8], 'Grouper');
eq('the phone number starting with + is protected too', grid[1][5], "'+62 878");

eq('the message column wraps', wrapped.some(([, c]) => c === 12), true);

locked = true; eq('a busy script says so', call(lead(5, 14)), { ok: false, error: 'busy' }); locked = false;
eq('unknown action refused', call({ secret: SECRET, action: 'delete-all' }), { ok: false, error: 'unknown action' });
eq('no mail without NOTIFY_TO', mails.length, 0);

eq('revoke an editor', call({ secret: SECRET, action: 'revoke', email: 'Fired@JBM.test ' }), { ok: true, revoked: true, removed: ['editor'] });
eq('the editor is gone from the list', shareList.editors, ['boss@jbm.test']);
eq('revoke a viewer', call({ secret: SECRET, action: 'revoke', email: 'v@jbm.test' }), { ok: true, revoked: true, removed: ['viewer'] });
eq('revoke someone who has no access: nothing to do, still ok', call({ secret: SECRET, action: 'revoke', email: 'nobody@jbm.test' }), { ok: true, revoked: true, removed: [] });
eq('the owner cannot be revoked', call({ secret: SECRET, action: 'revoke', email: 'owner@jbm.test' }).revoked, false);
eq('a bad address is refused', call({ secret: SECRET, action: 'revoke', email: 'nope' }).ok, false);
eq('the others keep their access', [shareList.editors, shareList.commenters], [['boss@jbm.test'], ['c@jbm.test']]);

// the optional mail: HTML is escaped
const withMail = code.replace("const NOTIFY_TO = '';", "const NOTIFY_TO = 'team@jbm.test';");
const ctx2 = { ...ctx };
vm.createContext(ctx2);
vm.runInContext(withMail, ctx2);
grid = [];
vm.runInContext('doPost', ctx2)({ postData: { contents: JSON.stringify(lead(1, 99, { 3: '<script>alert(1)</script>', 11: 'a "q" & b\nline2' })) } });
eq('mail is sent when NOTIFY_TO is set', mails.length, 1);
eq('mail HTML is escaped', [mails[0].htmlBody.includes('<script>'), mails[0].htmlBody.includes('&lt;script&gt;'), mails[0].htmlBody.includes('a &quot;q&quot; &amp; b<br>line2')], [false, true, true]);

if (fails.length) { console.log('\nFAILED:\n' + fails.join('\n')); process.exit(1); }
console.log('\nall Apps Script checks passed');
