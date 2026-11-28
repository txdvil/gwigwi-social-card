import json, uuid

def nid():
    return str(uuid.uuid4())

UPDATER_VERSION = "1.0.0"

CONFIG_JS = r"""// ================== ⚙️ UPDATER CONFIG — ISI DI SINI ==================
const UPDATER = {
  // Alamat n8n Anda
  n8n_url: 'https://n8n.thomm.my.id',

  // n8n → Settings → n8n API → Create an API key
  n8n_api_key: 'ISI_API_KEY_N8N',

  // ID workflow utama "GwiGwi — Auto Post": lihat URL saat workflow dibuka,
  // misalnya n8n.thomm.my.id/workflow/AbCdEf123  →  'AbCdEf123'
  workflow_id: 'ISI_ID_WORKFLOW_UTAMA',

  // Sumber versi terbaru (biarkan)
  github_raw: 'https://raw.githubusercontent.com/txdvil/gwigwi-social-card/main/n8n/gwigwi-n8n-workflow.json',

  // true = paksa pasang ulang walau versinya sama (untuk perbaikan darurat)
  force: false,
};
// =====================================================================
const base = UPDATER.n8n_url.replace(/\/+$/, '');
return [{ json: { ...UPDATER, api: base + '/api/v1' } }];"""

MERGE_JS = r"""const cfg = $('⚙️ UPDATER CONFIG').first().json;
const latest = $('Ambil versi terbaru (GitHub)').first().json;
const cur = $('Ambil workflow saat ini').first().json;

const ver = (wf) => {
  const n = (wf.nodes || []).find((x) => x.name === 'Siapkan config');
  const m = n && String((n.parameters || {}).jsCode || '').match(/WORKFLOW_VERSION = '([\d.]+)'/);
  return m ? m[1] : '0.0.0';
};
const cmp = (a, b) => {
  const x = a.split('.').map(Number), y = b.split('.').map(Number);
  for (let i = 0; i < 3; i++) { if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) - (y[i] || 0); }
  return 0;
};

if (!Array.isArray(latest.nodes) || !latest.connections) {
  throw new Error('File workflow dari GitHub tidak valid. Update dibatalkan.');
}
if (!Array.isArray(cur.nodes)) {
  throw new Error('Workflow utama tidak bisa dibaca. Cek workflow_id dan API key.');
}

const from = ver(cur), to = ver(latest);
if (cmp(to, from) <= 0 && !cfg.force) {
  return [{ json: { action: 'none', from, to, message: `✅ Sudah versi terbaru (${from}).` } }];
}

const byName = Object.fromEntries(cur.nodes.map((n) => [n.name, n]));
const userCfg = byName['⚙️ CONFIG'];
if (!userCfg || !String((userCfg.parameters || {}).jsCode || '').includes('__user')) {
  throw new Error('Node ⚙️ CONFIG versi lama (sebelum 2.0.0) atau tidak ditemukan. Impor workflow 2.0.0 secara manual sekali, lalu Updater bisa dipakai. Update dibatalkan agar token tidak hilang.');
}

const clone = (o) => JSON.parse(JSON.stringify(o));
const nodes = latest.nodes.map((n) => {
  const c = clone(n);
  const old = byName[n.name];
  if (n.name === '⚙️ CONFIG') c.parameters = clone(userCfg.parameters);   // token & secret Anda dipertahankan
  if (old && old.webhookId && c.webhookId) c.webhookId = old.webhookId;    // URL webhook tetap sama
  if (old && old.id) c.id = old.id;
  if (old && old.position && n.name === '⚙️ CONFIG') c.position = old.position;
  return c;
});

const allowedSettings = ['executionOrder', 'saveDataErrorExecution', 'saveDataSuccessExecution', 'saveManualExecutions', 'saveExecutionProgress', 'executionTimeout', 'errorWorkflow', 'timezone'];
const pick = (s) => Object.fromEntries(Object.entries(s || {}).filter(([k]) => allowedSettings.includes(k)));

const update = {
  name: cur.name,
  nodes,
  connections: latest.connections,
  settings: { ...pick(cur.settings), ...pick(latest.settings) },
};
if (cur.staticData) update.staticData = cur.staticData;            // token hasil refresh (Threads, Pinterest) dipertahankan

const stamp = new Date().toISOString().slice(0, 16).replace('T', ' ');
const backup = {
  name: `${cur.name} — backup v${from} (${stamp})`,
  nodes: cur.nodes.map((n) => { const c = clone(n); delete c.webhookId; return c; }),
  connections: cur.connections,
  settings: pick(cur.settings),
};

return [{ json: { action: 'update', from, to, was_active: !!cur.active, update, backup } }];"""

nodes, conns = [], {}

def add(name, type_, ver, params, pos, **extra):
    n = {"parameters": params, "id": nid(), "name": name, "type": type_, "typeVersion": ver, "position": pos}
    n.update(extra)
    nodes.append(n)

def link(a, b, out=0):
    conns.setdefault(a, {"main": []})
    while len(conns[a]["main"]) <= out:
        conns[a]["main"].append([])
    conns[a]["main"][out].append({"node": b, "type": "main", "index": 0})

def code(name, js, pos):
    add(name, "n8n-nodes-base.code", 2, {"jsCode": js}, pos)

API_KEY = [("X-N8N-API-KEY", "={{ $('⚙️ UPDATER CONFIG').first().json.n8n_api_key }}")]
API = "={{ $('⚙️ UPDATER CONFIG').first().json.api }}"

def http(name, method, url, pos, headers=None, json_body=None, json_response=False, on_error=None):
    p = {"method": method, "url": url, "options": {}}
    if headers:
        p["sendHeaders"] = True
        p["headerParameters"] = {"parameters": [{"name": k, "value": v} for k, v in headers]}
    if json_body:
        p["sendBody"] = True
        p["specifyBody"] = "json"
        p["jsonBody"] = json_body
    if json_response:
        p["options"] = {"response": {"response": {"responseFormat": "json"}}}
    extra = {"retryOnFail": True, "maxTries": 3, "waitBetweenTries": 3000}
    if on_error:
        extra["onError"] = on_error
    add(name, "n8n-nodes-base.httpRequest", 4.2, p, pos, **extra)

add("Tiap hari jam 04.00", "n8n-nodes-base.scheduleTrigger", 1.2,
    {"rule": {"interval": [{"field": "days", "daysInterval": 1, "triggerAtHour": 4, "triggerAtMinute": 17}]}}, [0, 200])
add("Update sekarang (manual)", "n8n-nodes-base.manualTrigger", 1, {}, [0, 380])
code("⚙️ UPDATER CONFIG", CONFIG_JS, [240, 290])
link("Tiap hari jam 04.00", "⚙️ UPDATER CONFIG")
link("Update sekarang (manual)", "⚙️ UPDATER CONFIG")

http("Ambil versi terbaru (GitHub)", "GET", "={{ $json.github_raw }}?t={{ Date.now() }}", [480, 290], json_response=True)
link("⚙️ UPDATER CONFIG", "Ambil versi terbaru (GitHub)")
http("Ambil workflow saat ini", "GET", "=" + API[1:] + "/workflows/{{ $('⚙️ UPDATER CONFIG').first().json.workflow_id }}",
     [720, 290], headers=API_KEY)
link("Ambil versi terbaru (GitHub)", "Ambil workflow saat ini")
code("Bandingkan & siapkan update", MERGE_JS, [960, 290])
link("Ambil workflow saat ini", "Bandingkan & siapkan update")

code("Perlu update?", "const d = $input.first().json;\nreturn d.action === 'update' ? [{ json: d }] : [];", [1200, 200])
code("Sudah terbaru", "return [{ json: { hasil: $input.first().json.message } }];", [1200, 400])
code("Gate sudah terbaru", "const d = $input.first().json;\nreturn d.action === 'none' ? [{ json: d }] : [];", [1080, 400])
link("Bandingkan & siapkan update", "Perlu update?")
link("Bandingkan & siapkan update", "Gate sudah terbaru")
link("Gate sudah terbaru", "Sudah terbaru")

http("Simpan backup", "POST", "=" + API[1:] + "/workflows", [1440, 200], headers=API_KEY,
     json_body="={{ JSON.stringify($json.backup) }}", on_error="continueErrorOutput")
link("Perlu update?", "Simpan backup")
http("Perbarui workflow utama", "PUT", "=" + API[1:] + "/workflows/{{ $('⚙️ UPDATER CONFIG').first().json.workflow_id }}",
     [1680, 200], headers=API_KEY,
     json_body="={{ JSON.stringify($('Perlu update?').first().json.update) }}", on_error="continueErrorOutput")
link("Simpan backup", "Perbarui workflow utama", 0)
code("Perlu publish?", "const d = $('Perlu update?').first().json;\nreturn d.was_active ? [{ json: d }] : [{ json: { ...d, skip_publish: true } }];", [1900, 200])
link("Perbarui workflow utama", "Perlu publish?", 0)
code("Gate publish", "const d = $input.first().json;\nreturn d.skip_publish ? [] : [{ json: d }];", [2020, 120])
code("Gate tanpa publish", "const d = $input.first().json;\nreturn d.skip_publish ? [{ json: d }] : [];", [2020, 300])
link("Perlu publish?", "Gate publish")
link("Perlu publish?", "Gate tanpa publish")
http("Publish ulang", "POST", "=" + API[1:] + "/workflows/{{ $('⚙️ UPDATER CONFIG').first().json.workflow_id }}/activate",
     [2240, 120], headers=API_KEY, on_error="continueErrorOutput")
link("Gate publish", "Publish ulang")
code("✅ Update berhasil", r"""const d = $('Perlu update?').first().json;
return [{ json: { hasil: `✅ Workflow utama diperbarui dari v${d.from} ke v${d.to}. Backup v${d.from} tersimpan sebagai workflow nonaktif.` } }];""", [2480, 200])
link("Publish ulang", "✅ Update berhasil", 0)
link("Gate tanpa publish", "✅ Update berhasil")
code("❌ Update gagal", r"""const j = $input.first().json || {};
const e = j.error || {};
const msg = e.description || e.message || JSON.stringify(j).slice(0, 400);
return [{ json: { hasil: '❌ Update gagal: ' + msg + ' — workflow utama tetap memakai versi lama (kecuali gagal di langkah Publish: buka workflow utama lalu klik Publish manual).' } }];""", [1900, 420])
for n in ["Simpan backup", "Perbarui workflow utama", "Publish ulang"]:
    link(n, "❌ Update gagal", 1)

nodes.append({"parameters": {"content": "## GwiGwi — Updater v" + UPDATER_VERSION + "\nMemperbarui workflow **GwiGwi — Auto Post** dari GitHub setiap hari.\n\n1. Isi **⚙️ UPDATER CONFIG** (API key n8n + ID workflow utama).\n2. **Publish/Activate** workflow ini.\n3. Uji: klik **Update sekarang (manual)** → Execute.\n\nNode ⚙️ CONFIG & token hasil refresh di workflow utama **tidak ditimpa**. Versi lama disimpan sebagai backup (nonaktif).", "height": 260, "width": 400, "color": 4},
              "id": nid(), "name": "Catatan", "type": "n8n-nodes-base.stickyNote", "typeVersion": 1, "position": [-80, -120]})

names = {n["name"] for n in nodes}
for a, c in conns.items():
    assert a in names, a
    for outs in c["main"]:
        for t in outs:
            assert t["node"] in names, t["node"]

wf = {"name": "GwiGwi — Updater", "nodes": nodes, "connections": conns,
      "settings": {"executionOrder": "v1", "saveDataErrorExecution": "all", "saveDataSuccessExecution": "all", "saveManualExecutions": True},
      "pinData": {}, "active": False}
json.dump(wf, open("gwigwi-n8n-updater.json", "w"), ensure_ascii=False, indent=2)
print(len(nodes), "nodes OK")
