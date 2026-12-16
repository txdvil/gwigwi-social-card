import json, uuid

def nid():
    return str(uuid.uuid4())

WORKFLOW_VERSION = "2.2.0"

CONFIG_JS = r"""// ================== ⚙️ CONFIG — ISI DI SINI ==================
// Node ini TIDAK ditimpa saat workflow diperbarui otomatis oleh "GwiGwi — Updater".
// Isi token & secret Anda di bawah. Kolom kosong = fitur itu tidak dipakai.
const CONFIG = {
  // Salin dari WordPress: Settings → GwiGwi Social Card → Secret key
  secret: 'TEMPEL_SECRET_DARI_WORDPRESS',

  // API key Claude: dari console.anthropic.com, ATAU API key router (mis. Classai)
  anthropic_api_key: 'sk-ant-...',
  // Kosong = API resmi Anthropic. Pakai Classai: 'https://router.classai.id'
  claude_base_url: '',

  // Instagram (Unified login): "id" dari /me/assigned_instagram_accounts
  ig_user_id: '',
  ig_access_token: '',

  // Threads
  threads_access_token: '',

  // Facebook Page
  fb_page_id: '',
  fb_page_token: '',

  // Pinterest (kosongkan pinterest_board_id untuk menonaktifkan)
  pinterest_app_id: '',
  pinterest_app_secret: '',
  pinterest_board_id: '',

  // Opsional — kosong = pakai bawaan dari node "Siapkan config":
  // claude_model: 'claude-sonnet-5-5',   // di router, pakai nama model versi router (lihat dashboard router)
  // caption_language: 'Bahasa Indonesia',
};
// =============================================================
return [{ json: { ...$input.first().json, __user: CONFIG } }];"""

MERGE_JS = r"""// Dikelola otomatis — JANGAN diedit (akan ditimpa saat update). Isi token di node ⚙️ CONFIG.
const WORKFLOW_VERSION = '__WFVER__';
const DEFAULTS = {
  claude_model: 'claude-sonnet-5-5',
  claude_base_url: 'https://api.anthropic.com',
  caption_language: 'Bahasa Indonesia',
  ig_api_version: 'v26.0',
  fb_api_version: 'v26.0',
  pinterest_api_base: 'https://api.pinterest.com/v5',
  pinterest_redirect_uri: 'https://n8n.thomm.my.id/webhook/pinterest',
};

const input = $input.first().json;
const CONFIG = { ...DEFAULTS };
for (const [k, v] of Object.entries(input.__user || {})) {
  if (v !== '' && v !== null && v !== undefined) CONFIG[k] = v;
}

// Token yang sudah di-refresh otomatis disimpan di sini.
// Kalau Anda menempel token BARU di ⚙️ CONFIG, token baru itulah yang dipakai.
const store = $getWorkflowStaticData('global');
function token(key) {
  if (CONFIG[key] && store[key + '_seed'] !== CONFIG[key]) {
    store[key + '_seed'] = CONFIG[key];
    store[key] = CONFIG[key];
  }
  return store[key] || CONFIG[key] || '';
}

let trigger = 'schedule';
if (input.headers !== undefined) {
  trigger = (input.body && input.body.event) ? 'webhook' : 'pinterest';
}

return [{
  json: {
    trigger,
    workflow_version: WORKFLOW_VERSION,
    headers: input.headers || {},
    body: input.body || {},
    query: input.query || {},
    config: {
      ...CONFIG,
      ig_access_token: token('ig_access_token'),
      threads_access_token: token('threads_access_token'),
      pinterest_access_token: store.pinterest_access_token || '',
      pinterest_refresh_token: store.pinterest_refresh_token || '',
    },
  },
}];""".replace("__WFVER__", WORKFLOW_VERSION)

VALIDATE_JS = r"""const it = $input.first().json;
if (it.trigger !== 'webhook') return [];          // jalur jadwal → berhenti di sini

const sent = it.headers['x-gwigwi-secret'] || '';
if (!it.config.secret || sent !== it.config.secret) {
  throw new Error('Secret dari WordPress tidak cocok. Samakan secret di node ⚙️ CONFIG.');
}

const p = it.body;
if (p.event === 'test') return [];                 // tombol "Tes koneksi" di WordPress
if (p.event === 'story_only') {
  if (!p.story_url) throw new Error('Story dari WordPress tidak punya story_url.');
} else if (!p.image_url || !p.url) throw new Error('Data dari WordPress tidak lengkap (image_url / url).');

const system = `Kamu social media editor GwiGwi (gwigwi.com), media online tentang pop culture Jepang, teknologi/gadget, anime, manga, game, dan film.
Tulis caption dalam ${it.config.caption_language}, gaya santai tapi informatif, seperti media yang dekat dengan pembacanya.
Aturan:
- Hanya pakai fakta yang ada di artikel. Jangan mengarang angka, tanggal, harga, atau kutipan.
- Jangan menulis ulang judul persis; buka dengan hook yang bikin penasaran.
- Emoji secukupnya (maks 3).
__FORMAT__

instagram:
- 2–4 paragraf pendek (total maks 1.200 karakter).
- JANGAN tulis URL apa pun (link di caption Instagram tidak bisa diklik).
- Tutup dengan CTA: ajak baca selengkapnya di gwigwi.com lewat link di bio.
- Baris terakhir: 3–5 hashtag relevan (huruf kecil), termasuk #gwigwi.

threads:
- Maks 380 karakter, 1–2 kalimat + CTA singkat ajak baca selengkapnya.
- JANGAN tulis URL (akan ditambahkan otomatis di akhir).
- Tanpa hashtag.

facebook:
- 2–3 paragraf pendek (total maks 900 karakter), boleh sedikit lebih lengkap dari Threads.
- JANGAN tulis URL (link artikel ditambahkan otomatis di akhir).
- Tutup dengan CTA ajak baca selengkapnya di gwigwi.com.
- Maks 3 hashtag di baris terakhir, termasuk #gwigwi.

pinterest:
- title: maks 90 karakter, kaya kata kunci yang dicari orang (judul game/anime/gadget), tanpa emoji.
- description: maks 450 karakter, 2–3 kalimat informatif dengan kata kunci natural + ajakan baca di gwigwi.com, boleh 2–4 hashtag di akhir. Jangan tulis URL.`;

const nSlides = Array.isArray(p.carousel) ? p.carousel.length : 0;
const carouselInfo = nSlides
  ? `\nFORMAT: postingan ini CAROUSEL (sampul + ${nSlides} slide, satu per poin listicle: ${p.carousel.map(c => c.title).join('; ')}). Di Instagram, Threads, dan Facebook ajak pembaca menggeser (swipe) untuk melihat daftarnya. Jangan sebutkan semua poin di caption, cukup 1–2 sebagai teaser.`
  : '';
const user = `Judul: ${p.title}${carouselInfo}
Kategori: ${(p.categories || []).join(', ')}
Tag: ${(p.tags || []).join(', ')}
Ringkasan: ${p.excerpt}
Isi artikel (potongan):
${p.content}`;

// API resmi Anthropic: hasil lewat tool (selalu JSON valid). Router pihak ketiga (mis. Classai) belum tentu
// meneruskan tools, jadi di sana minta satu objek JSON lewat instruksi.
const base = String(it.config.claude_base_url || 'https://api.anthropic.com').trim().replace(/\/+$/, '').replace(/\/v1$/, '');
const official = /^https:\/\/api\.anthropic\.com$/i.test(base);
const FORMAT_TOOL = 'WAJIB: kirim hasilnya dengan memanggil tool tulis_caption satu kali dan isi semua kolom. Jangan menulis teks lain.';
const FORMAT_JSON = 'WAJIB: jawab HANYA dengan satu objek JSON valid, tanpa teks pembuka/penutup dan tanpa blok kode, dengan bentuk persis:\n{"instagram":"...","threads":"...","facebook":"...","pinterest":{"title":"...","description":"..."}}';
const body = {
  model: it.config.claude_model,
  max_tokens: 3000,
  system: system.replace('__FORMAT__', official ? FORMAT_TOOL : FORMAT_JSON),
  messages: [{ role: 'user', content: user }],
};
if (official) {
  body.tools = TOOLS_DEF();
  body.tool_choice = { type: 'auto' };
}

return [{
  json: {
    post: p,
    config: it.config,
    claudeUrl: base + '/v1/messages',
    claudeBody: body,
  },
}];

function TOOLS_DEF() { return [{
        name: 'tulis_caption',
        description: 'Simpan caption media sosial untuk artikel ini.',
        input_schema: {
          type: 'object',
          properties: {
            instagram: { type: 'string', description: 'Caption Instagram, tanpa URL' },
            threads: { type: 'string', description: 'Teks Threads maks 380 karakter, tanpa URL' },
            facebook: { type: 'string', description: 'Caption Facebook Page, tanpa URL' },
            pinterest: {
              type: 'object',
              properties: {
                title: { type: 'string', description: 'Judul pin maks 90 karakter' },
                description: { type: 'string', description: 'Deskripsi pin maks 450 karakter' },
              },
              required: ['title', 'description'],
            },
          },
          required: ['instagram', 'threads', 'facebook', 'pinterest'],
        },
      }];
}"""

PARSE_JS = r"""const res = $input.first().json;
const prev = $('Validasi & siapkan prompt').first().json;
const p = prev.post;

// Story dari antrean: tanpa caption AI.
if (res.story_only) {
  return [{ json: {
    post_id: p.post_id, image_url: p.image_url || '', url: p.url, callback_url: p.callback_url,
    instagram_caption: '', threads_text: '', facebook_caption: '',
    pinterest_title: '', pinterest_description: '', title: p.title || '',
    targets: p.targets || {}, story_url: p.story_url || '', story_type: p.story_type || '',
    carousel: [], pinterest_image_url: p.image_url || '', pin_carousel: false,
    config: prev.config,
  } }];
}

if (res.error) throw new Error('Claude API error: ' + (res.error.message || JSON.stringify(res.error)));
let blocks = Array.isArray(res.content) ? res.content : [];
// Sebagian router membalas format OpenAI (choices[0].message.content).
if (!blocks.length && res.choices && res.choices[0] && res.choices[0].message) {
  blocks = [{ type: 'text', text: String(res.choices[0].message.content || '') }];
}
const tool = blocks.find(c => c.type === 'tool_use' && c.input);
let cap = tool ? tool.input : null;
if (!cap) {
  // Cadangan: balasan berupa teks JSON
  const text = blocks.filter(c => c.type === 'text').map(c => c.text).join('').replace(/```(?:json)?/g, '');
  const a = text.indexOf('{'), b = text.lastIndexOf('}');
  try { cap = JSON.parse(text.slice(a, b + 1)); } catch (err) { cap = null; }
  if (!cap) {
    const why = res.stop_reason === 'max_tokens' ? ' (balasan terpotong: batas token tercapai)' : '';
    throw new Error('Balasan Claude tidak bisa dibaca' + why + ': ' + text.slice(0, 200));
  }
}
if (res.stop_reason === 'max_tokens' && !tool) throw new Error('Balasan Claude terpotong (batas token tercapai).');

let ig = String(cap.instagram || '').trim();
if (!ig) throw new Error('Caption Instagram kosong.');
if (ig.length > 2200) ig = ig.slice(0, 2190).trimEnd() + '…';

// Threads: maks 500 karakter termasuk link
const tail = '\n\n' + p.url;
let th = String(cap.threads || '').replace(p.url, '').trim();
const room = 500 - tail.length;
if (th.length > room) th = th.slice(0, room - 1).trimEnd() + '…';
th = th + tail;

// Facebook: link bisa diklik, taruh di akhir
let fb = String(cap.facebook || cap.instagram || '').replace(p.url, '').trim();
if (fb.length > 5000) fb = fb.slice(0, 4990).trimEnd() + '…';
fb = fb + '\n\n👉 Baca selengkapnya: ' + p.url;

return [{
  json: {
    post_id: p.post_id,
    image_url: p.image_url,
    url: p.url,
    callback_url: p.callback_url,
    instagram_caption: ig,
    threads_text: th,
    facebook_caption: fb,
    pinterest_title: String((cap.pinterest && cap.pinterest.title) || p.title).trim().slice(0, 100),
    pinterest_description: String((cap.pinterest && cap.pinterest.description) || p.excerpt || '').replace(p.url, '').trim().slice(0, 500),
    title: p.title,
    targets: p.targets || {},
    story_url: p.story_url || '',
    story_type: p.story_type || '',
    carousel: (Array.isArray(p.carousel) ? p.carousel : []).filter(c => c && c.url).slice(0, 9),
    pinterest_image_url: p.pinterest_image_url || p.image_url,
    pin_carousel: p.pin_carousel !== false,
    config: prev.config,
  },
}];"""

def ok_js(platform, label):
    return r"""const d = $('Ambil caption').first().json;
const j = $input.first().json;
return [{ json: {
  callback_url: d.callback_url, secret: d.config.secret,
  report: { post_id: d.post_id, platform: '%s', status: 'success',
            message: 'Terposting di %s', url: j.permalink || '' },
}}];""" % (platform, label)

def fail_js(platform, label):
    return r"""const d = $('Ambil caption').first().json;
const j = $input.first().json || {};
const e = j.error || {};
let msg = e.description || e.message || JSON.stringify(j).slice(0, 300);
return [{ json: {
  callback_url: d.callback_url, secret: d.config.secret,
  report: { post_id: d.post_id, platform: '%s', status: 'error',
            message: 'Gagal posting ke %s: ' + String(msg).slice(0, 250), url: '' },
}}];""" % (platform, label)

REFRESH_GATE_JS = r"""const it = $input.first().json;
if (it.trigger !== 'schedule') return [];   // jalur webhook → berhenti di sini
return [{ json: { config: it.config } }];"""

SAVE_TOKENS_JS = r"""const store = $getWorkflowStaticData('global');
const out = {};
const th = $('Refresh token Threads').first().json;
if (th && th.access_token) { store.threads_access_token = th.access_token; out.threads = 'diperbarui, berlaku ' + Math.round((th.expires_in||0)/86400) + ' hari'; }
else out.threads = 'GAGAL: ' + JSON.stringify(th).slice(0, 200);
return [{ json: out }];"""

nodes, conns = [], {}

def add(name, type_, ver, params, pos, **extra):
    n = {"parameters": params, "id": nid(), "name": name, "type": type_, "typeVersion": ver, "position": pos}
    n.update(extra)
    nodes.append(n)
    return name

def link(a, b, out=0):
    conns.setdefault(a, {"main": []})
    while len(conns[a]["main"]) <= out:
        conns[a]["main"].append([])
    conns[a]["main"][out].append({"node": b, "type": "main", "index": 0})

def code(name, js, pos):
    return add(name, "n8n-nodes-base.code", 2, {"jsCode": js}, pos)

def http(name, method, url, pos, query=None, body_form=None, json_body=None, headers=None, retry=None, on_error=None, always=False):
    p = {"method": method, "url": url, "options": {}}
    if query:
        p["sendQuery"] = True
        p["queryParameters"] = {"parameters": [{"name": k, "value": v} for k, v in query]}
    if headers:
        p["sendHeaders"] = True
        p["headerParameters"] = {"parameters": [{"name": k, "value": v} for k, v in headers]}
    if body_form:
        p["sendBody"] = True
        p["contentType"] = "form-urlencoded"
        p["bodyParameters"] = {"parameters": [{"name": k, "value": v} for k, v in body_form]}
    if json_body:
        p["sendBody"] = True
        p["specifyBody"] = "json"
        p["jsonBody"] = json_body
    extra = {}
    if retry:
        extra.update({"retryOnFail": True, "maxTries": retry[0], "waitBetweenTries": retry[1]})
    if on_error:
        extra["onError"] = on_error
    if always:
        extra["alwaysOutputData"] = True
    return add(name, "n8n-nodes-base.httpRequest", 4.2, p, pos, **extra)

def wait(name, secs, pos):
    return add(name, "n8n-nodes-base.wait", 1.1, {"amount": secs, "unit": "seconds"}, pos, webhookId=nid())

# ---- triggers & config
add("Webhook WordPress", "n8n-nodes-base.webhook", 2,
    {"httpMethod": "POST", "path": "gwigwi-social", "responseMode": "responseNode", "options": {}},
    [0, 300], webhookId=nid())
# Balas "OK" ke WordPress SEGERA (cabang paling atas = dijalankan pertama), proses posting lanjut di belakang.
add("Balas OK ke WordPress", "n8n-nodes-base.respondToWebhook", 1.1,
    {"respondWith": "json", "responseBody": "={{ JSON.stringify({ ok: true, message: 'Workflow was started' }) }}", "options": {}},
    [200, 120])
link("Webhook WordPress", "Balas OK ke WordPress")
add("Tiap 7 hari (refresh token)", "n8n-nodes-base.scheduleTrigger", 1.2,
    {"rule": {"interval": [{"field": "days", "daysInterval": 7, "triggerAtHour": 3}]}}, [0, 1300])
code("⚙️ CONFIG", CONFIG_JS, [200, 500])
code("Siapkan config", MERGE_JS, [360, 500])
link("⚙️ CONFIG", "Siapkan config")
link("Webhook WordPress", "⚙️ CONFIG")
link("Tiap 7 hari (refresh token)", "⚙️ CONFIG")

# ---- main flow
code("Validasi & siapkan prompt", VALIDATE_JS, [480, 300])
link("Siapkan config", "Validasi & siapkan prompt")
http("Claude: tulis caption", "POST", "={{ $json.claudeUrl }}", [720, 300],
     headers=[("x-api-key", "={{ $json.config.anthropic_api_key }}"), ("anthropic-version", "2023-06-01")],
     json_body="={{ JSON.stringify($json.claudeBody) }}", retry=(3, 5000))
code("Perlu caption AI?", "const d = $input.first().json;\nreturn d.post.event === 'story_only' ? [] : [{ json: d }];", [600, 300])
code("Story dari antrean?", "const d = $input.first().json;\nreturn d.post.event === 'story_only' ? [{ json: { story_only: true } }] : [];", [720, 140])
link("Validasi & siapkan prompt", "Perlu caption AI?")
link("Validasi & siapkan prompt", "Story dari antrean?")
link("Perlu caption AI?", "Claude: tulis caption")
link("Story dari antrean?", "Ambil caption")
code("Ambil caption", PARSE_JS, [960, 300])
link("Claude: tulis caption", "Ambil caption")

IG = "=https://graph.facebook.com/{{ $('Ambil caption').first().json.config.ig_api_version }}/{{ $('Ambil caption').first().json.config.ig_user_id }}"
IGTOK = "={{ $('Ambil caption').first().json.config.ig_access_token }}"
http("IG: buat container", "POST", IG + "/media", [1200, 160],
     body_form=[("image_url", "={{ $json.image_url }}"), ("caption", "={{ $json.instagram_caption }}"), ("access_token", IGTOK)],
     retry=(2, 5000), on_error="continueErrorOutput")
code("IG: gambar tunggal?", "const d = $input.first().json;\nreturn (d.carousel || []).length ? [] : [{ json: d }];", [1140, 160])
link("Mode: IG feed?", "IG: gambar tunggal?")
link("IG: gambar tunggal?", "IG: buat container")
wait("IG: tunggu 20 dtk", 20, [1440, 100])
link("IG: buat container", "IG: tunggu 20 dtk", 0)
http("IG: publish", "POST", IG + "/media_publish", [1680, 100],
     body_form=[("creation_id", "={{ $('IG: buat container').first().json.id }}"), ("access_token", IGTOK)],
     retry=(5, 5000), on_error="continueErrorOutput")
link("IG: tunggu 20 dtk", "IG: publish")
http("IG: ambil link", "GET", "=https://graph.facebook.com/{{ $('Ambil caption').first().json.config.ig_api_version }}/{{ $json.id }}", [1920, 60],
     query=[("fields", "permalink"), ("access_token", IGTOK)], on_error="continueRegularOutput", always=True)
link("IG: publish", "IG: ambil link", 0)
code("IG sukses", ok_js("instagram", "Instagram"), [2160, 60])
link("IG: ambil link", "IG sukses")
code("IG gagal", fail_js("instagram", "Instagram"), [1920, 260])
link("IG: buat container", "IG gagal", 1)
link("IG: publish", "IG gagal", 1)

TH = "https://graph.threads.com/v1.0"
THTOK = "={{ $('Ambil caption').first().json.config.threads_access_token }}"
http("Threads: buat container", "POST", TH + "/me/threads", [1200, 480],
     body_form=[("media_type", "IMAGE"), ("image_url", "={{ $json.image_url }}"), ("text", "={{ $json.threads_text }}"), ("access_token", THTOK)],
     retry=(2, 5000), on_error="continueErrorOutput")
code("Threads: gambar tunggal?", "const d = $input.first().json;\nreturn (d.carousel || []).length ? [] : [{ json: d }];", [1140, 480])
link("Mode: Threads?", "Threads: gambar tunggal?")
link("Threads: gambar tunggal?", "Threads: buat container")
wait("Threads: tunggu 30 dtk", 30, [1440, 440])
link("Threads: buat container", "Threads: tunggu 30 dtk", 0)
http("Threads: publish", "POST", TH + "/me/threads_publish", [1680, 440],
     body_form=[("creation_id", "={{ $('Threads: buat container').first().json.id }}"), ("access_token", THTOK)],
     retry=(5, 5000), on_error="continueErrorOutput")
link("Threads: tunggu 30 dtk", "Threads: publish")
http("Threads: ambil link", "GET", "=" + TH + "/{{ $json.id }}", [1920, 400],
     query=[("fields", "permalink"), ("access_token", THTOK)], on_error="continueRegularOutput", always=True)
link("Threads: publish", "Threads: ambil link", 0)
code("Threads sukses", ok_js("threads", "Threads"), [2160, 400])
link("Threads: ambil link", "Threads sukses")
code("Threads gagal", fail_js("threads", "Threads"), [1920, 600])
link("Threads: buat container", "Threads gagal", 1)
link("Threads: publish", "Threads gagal", 1)

FBV = "={{ $('Ambil caption').first().json.config.fb_api_version }}"
CFG_FB = "$('Ambil caption').first().json.config"
http("FB: posting foto", "POST", "=https://graph.facebook.com/{{ $('Ambil caption').first().json.config.fb_api_version }}/{{ $json.config.fb_page_id }}/photos", [1200, 800],
     body_form=[("url", "={{ $json.image_url }}"), ("message", "={{ $json.facebook_caption }}"), ("published", "true"),
                ("access_token", "={{ $json.config.fb_page_token }}")],
     retry=(3, 5000), on_error="continueErrorOutput")
code("FB: gambar tunggal?", "const d = $input.first().json;\nreturn (d.carousel || []).length ? [] : [{ json: d }];", [1140, 800])
link("Mode: FB feed?", "FB: gambar tunggal?")
link("FB: gambar tunggal?", "FB: posting foto")
code("FB sukses", r"""const d = $('Ambil caption').first().json;
const j = $input.first().json;
const pid = j.post_id || j.id || '';
return [{ json: {
  callback_url: d.callback_url, secret: d.config.secret,
  report: { post_id: d.post_id, platform: 'facebook', status: 'success',
            message: 'Terposting di Facebook Page', url: pid ? 'https://www.facebook.com/' + pid : '' },
}}];""", [1440, 760])
link("FB: posting foto", "FB sukses", 0)
code("FB gagal", fail_js("facebook", "Facebook Page"), [1440, 900])
link("FB: posting foto", "FB gagal", 1)

# ================= CAROUSEL (listicle) =================
SPLIT_JS = r"""const d = $input.first().json;
const urls = [d.image_url].concat((d.carousel || []).map(c => c.url)).slice(0, 10);
if (urls.length < 2) return [];
return urls.map((u, i) => ({ json: { image_url: u, n: i + 1 } }));"""

def collect_js(split_node, out):
    return (r"""const want = $('%s').all().length;
const ids = $input.all().map(i => i.json.id).filter(Boolean);
if (!want || ids.length !== want) return [];   // ada item gagal → sudah dilaporkan lewat node "gagal"
const d = $('Ambil caption').first().json;
return [{ json: %s }];""" % (split_node, out))

def carousel_gate(name, mode_gate, pos):
    code(name, "const d = $input.first().json;\nreturn (d.carousel || []).length ? [{ json: d }] : [];", pos)
    link(mode_gate, name)

# ---- Instagram carousel ----
carousel_gate("IG: carousel?", "Mode: IG feed?", [1140, 300])
code("IG carousel: pecah item", SPLIT_JS, [1320, 300])
link("IG: carousel?", "IG carousel: pecah item")
http("IG carousel: buat item", "POST", IG + "/media", [1500, 300],
     body_form=[("image_url", "={{ $json.image_url }}"), ("is_carousel_item", "true"), ("access_token", IGTOK)],
     retry=(3, 5000), on_error="continueErrorOutput")
link("IG carousel: pecah item", "IG carousel: buat item")
code("IG carousel: kumpulkan", collect_js("IG carousel: pecah item", "{ children: ids.join(','), caption: d.instagram_caption }"), [1680, 300])
link("IG carousel: buat item", "IG carousel: kumpulkan", 0)
wait("IG carousel: tunggu 15 dtk", 15, [1860, 300])
link("IG carousel: kumpulkan", "IG carousel: tunggu 15 dtk")
http("IG carousel: buat album", "POST", IG + "/media", [2040, 300],
     body_form=[("media_type", "CAROUSEL"), ("children", "={{ $('IG carousel: kumpulkan').first().json.children }}"),
                ("caption", "={{ $('IG carousel: kumpulkan').first().json.caption }}"), ("access_token", IGTOK)],
     retry=(3, 10000), on_error="continueErrorOutput")
link("IG carousel: tunggu 15 dtk", "IG carousel: buat album")
wait("IG carousel: tunggu 20 dtk", 20, [2220, 300])
link("IG carousel: buat album", "IG carousel: tunggu 20 dtk", 0)
http("IG carousel: publish", "POST", IG + "/media_publish", [2400, 300],
     body_form=[("creation_id", "={{ $('IG carousel: buat album').first().json.id }}"), ("access_token", IGTOK)],
     retry=(5, 8000), on_error="continueErrorOutput")
link("IG carousel: tunggu 20 dtk", "IG carousel: publish")
link("IG carousel: publish", "IG: ambil link", 0)
for n in ["IG carousel: buat item", "IG carousel: buat album", "IG carousel: publish"]:
    link(n, "IG gagal", 1)

# ---- Threads carousel ----
carousel_gate("Threads: carousel?", "Mode: Threads?", [1140, 640])
code("Threads carousel: pecah item", SPLIT_JS, [1320, 640])
link("Threads: carousel?", "Threads carousel: pecah item")
http("Threads carousel: buat item", "POST", TH + "/me/threads", [1500, 640],
     body_form=[("media_type", "IMAGE"), ("image_url", "={{ $json.image_url }}"), ("is_carousel_item", "true"), ("access_token", THTOK)],
     retry=(3, 5000), on_error="continueErrorOutput")
link("Threads carousel: pecah item", "Threads carousel: buat item")
code("Threads carousel: kumpulkan", collect_js("Threads carousel: pecah item", "{ children: ids.join(','), text: d.threads_text }"), [1680, 640])
link("Threads carousel: buat item", "Threads carousel: kumpulkan", 0)
wait("Threads carousel: tunggu 30 dtk", 30, [1860, 640])
link("Threads carousel: kumpulkan", "Threads carousel: tunggu 30 dtk")
http("Threads carousel: buat album", "POST", TH + "/me/threads", [2040, 640],
     body_form=[("media_type", "CAROUSEL"), ("children", "={{ $('Threads carousel: kumpulkan').first().json.children }}"),
                ("text", "={{ $('Threads carousel: kumpulkan').first().json.text }}"), ("access_token", THTOK)],
     retry=(3, 10000), on_error="continueErrorOutput")
link("Threads carousel: tunggu 30 dtk", "Threads carousel: buat album")
wait("Threads carousel: tunggu 30 dtk (album)", 30, [2220, 640])
link("Threads carousel: buat album", "Threads carousel: tunggu 30 dtk (album)", 0)
http("Threads carousel: publish", "POST", TH + "/me/threads_publish", [2400, 640],
     body_form=[("creation_id", "={{ $('Threads carousel: buat album').first().json.id }}"), ("access_token", THTOK)],
     retry=(5, 8000), on_error="continueErrorOutput")
link("Threads carousel: tunggu 30 dtk (album)", "Threads carousel: publish")
link("Threads carousel: publish", "Threads: ambil link", 0)
for n in ["Threads carousel: buat item", "Threads carousel: buat album", "Threads carousel: publish"]:
    link(n, "Threads gagal", 1)

# ---- Facebook Page: postingan beberapa foto ----
carousel_gate("FB: carousel?", "Mode: FB feed?", [1140, 1100])
code("FB carousel: pecah item", SPLIT_JS, [1320, 1100])
link("FB: carousel?", "FB carousel: pecah item")
http("FB carousel: upload foto", "POST", "=https://graph.facebook.com/{{ " + CFG_FB + ".fb_api_version }}/{{ " + CFG_FB + ".fb_page_id }}/photos", [1500, 1100],
     body_form=[("url", "={{ $json.image_url }}"), ("published", "false"), ("access_token", "={{ " + CFG_FB + ".fb_page_token }}")],
     retry=(3, 5000), on_error="continueErrorOutput")
link("FB carousel: pecah item", "FB carousel: upload foto")
code("FB carousel: kumpulkan", collect_js("FB carousel: pecah item",
     "{ body: { message: d.facebook_caption, attached_media: ids.map(id => ({ media_fbid: id })), access_token: d.config.fb_page_token } }"), [1680, 1100])
link("FB carousel: upload foto", "FB carousel: kumpulkan", 0)
http("FB carousel: posting", "POST", "=https://graph.facebook.com/{{ " + CFG_FB + ".fb_api_version }}/{{ " + CFG_FB + ".fb_page_id }}/feed", [1860, 1100],
     json_body="={{ JSON.stringify($json.body) }}", retry=(3, 5000), on_error="continueErrorOutput")
link("FB carousel: kumpulkan", "FB carousel: posting")
link("FB carousel: posting", "FB sukses", 0)
link("FB carousel: upload foto", "FB gagal", 1)
link("FB carousel: posting", "FB gagal", 1)

http("Lapor ke WordPress", "POST", "={{ $json.callback_url }}", [2420, 330],
     headers=[("X-GwiGwi-Secret", "={{ $json.secret }}")],
     json_body="={{ JSON.stringify($json.report) }}", retry=(3, 5000), on_error="continueRegularOutput")
for n in ["IG sukses", "IG gagal", "Threads sukses", "Threads gagal", "FB sukses", "FB gagal"]:
    link(n, "Lapor ke WordPress")

# ---- token refresh flow
code("Jalur refresh token?", REFRESH_GATE_JS, [480, 1300])
link("Siapkan config", "Jalur refresh token?")
http("Refresh token Threads", "GET", "https://graph.threads.com/refresh_access_token", [720, 1300],
     query=[("grant_type", "th_refresh_token"), ("access_token", "={{ $json.config.threads_access_token }}")],
     on_error="continueRegularOutput", always=True, retry=(3, 5000))
link("Jalur refresh token?", "Refresh token Threads")
code("Simpan token baru", SAVE_TOKENS_JS, [960, 1300])
link("Refresh token Threads", "Simpan token baru")



# ================= MODE GATES =================
def gate(name, cond, pos):
    code(name, "const d = $input.first().json;\nconst t = d.targets || {};\nreturn (" + cond + ") ? [{ json: d }] : [];", pos)
    link("Ambil caption", name)
gate("Mode: IG feed?", "t.ig_feed !== false", [1080, 40])
gate("Mode: Threads?", "t.threads !== false", [1080, 480])
gate("Mode: FB feed?", "t.fb_feed !== false", [1080, 760])
gate("Mode: Pinterest?", "t.pinterest !== false", [1080, 980])
gate("Mode: IG story?", "t.ig_story === true && !!d.story_url", [1080, -460])
gate("Mode: FB story video?", "t.fb_story === true && !!d.story_url && d.story_type === 'video'", [1080, -260])
gate("Mode: FB story foto?", "t.fb_story === true && !!d.story_url && d.story_type === 'image'", [1080, -80])

CFG = "$('Ambil caption').first().json.config"
GF = "=https://graph.facebook.com/{{ " + CFG + ".fb_api_version }}/{{ " + CFG + ".fb_page_id }}"
FBTOK = "={{ " + CFG + ".fb_page_token }}"

# ---- Instagram Story ----
http("IG story: buat container", "POST", IG + "/media", [1300, -460],
     body_form=[("media_type", "STORIES"),
                ("={{ $json.story_type === 'video' ? 'video_url' : 'image_url' }}", "={{ $json.story_url }}"),
                ("access_token", IGTOK)],
     retry=(2, 5000), on_error="continueErrorOutput")
link("Mode: IG story?", "IG story: buat container")
wait("IG story: tunggu proses", 60, [1520, -500])
link("IG story: buat container", "IG story: tunggu proses", 0)
http("IG story: publish", "POST", IG + "/media_publish", [1740, -500],
     body_form=[("creation_id", "={{ $('IG story: buat container').first().json.id }}"), ("access_token", IGTOK)],
     retry=(5, 5000), on_error="continueErrorOutput")
link("IG story: tunggu proses", "IG story: publish")

def story_ok(name, platform, label, pos):
    code(name, r"""const d = $('Ambil caption').first().json;
return [{ json: {
  callback_url: d.callback_url, secret: d.config.secret,
  report: { post_id: d.post_id, platform: '%s', status: 'success',
            message: '%s (%s)', url: '' },
}}];""" % (platform, label, "' + (d.story_type === 'video' ? 'video' : 'gambar') + '"), pos)
    link(name, "Lapor ke WordPress")

story_ok("IG story sukses", "instagram_story", "Story terposting di Instagram", [1960, -540])
link("IG story: publish", "IG story sukses", 0)
code("IG story gagal", fail_js("instagram_story", "Instagram Story"), [1960, -420])
link("IG story: buat container", "IG story gagal", 1)
link("IG story: publish", "IG story gagal", 1)
link("IG story gagal", "Lapor ke WordPress")

# ---- Facebook Story (video: upload session) ----
http("FB story: mulai upload", "POST", GF + "/video_stories", [1300, -260],
     body_form=[("upload_phase", "start"), ("access_token", FBTOK)],
     retry=(2, 5000), on_error="continueErrorOutput")
link("Mode: FB story video?", "FB story: mulai upload")
http("FB story: upload video", "POST", "={{ $json.upload_url }}", [1520, -280],
     headers=[("Authorization", "=OAuth {{ " + CFG + ".fb_page_token }}"),
              ("file_url", "={{ $('Ambil caption').first().json.story_url }}")],
     retry=(3, 5000), on_error="continueErrorOutput")
link("FB story: mulai upload", "FB story: upload video", 0)
http("FB story: terbitkan video", "POST", GF + "/video_stories", [1740, -280],
     body_form=[("upload_phase", "finish"), ("video_id", "={{ $('FB story: mulai upload').first().json.video_id }}"), ("access_token", FBTOK)],
     retry=(5, 5000), on_error="continueErrorOutput")
link("FB story: upload video", "FB story: terbitkan video", 0)

# ---- Facebook Story (foto) ----
http("FB story: upload foto", "POST", GF + "/photos", [1300, -80],
     body_form=[("url", "={{ $json.story_url }}"), ("published", "false"), ("access_token", FBTOK)],
     retry=(2, 5000), on_error="continueErrorOutput")
link("Mode: FB story foto?", "FB story: upload foto")
http("FB story: terbitkan foto", "POST", GF + "/photo_stories", [1520, -80],
     body_form=[("photo_id", "={{ $json.id }}"), ("access_token", FBTOK)],
     retry=(3, 5000), on_error="continueErrorOutput")
link("FB story: upload foto", "FB story: terbitkan foto", 0)

story_ok("FB story sukses", "facebook_story", "Story terposting di Facebook Page", [1960, -240])
link("FB story: terbitkan video", "FB story sukses", 0)
link("FB story: terbitkan foto", "FB story sukses", 0)
code("FB story gagal", fail_js("facebook_story", "Facebook Story"), [1960, -120])
for n in ["FB story: mulai upload", "FB story: upload video", "FB story: terbitkan video", "FB story: upload foto", "FB story: terbitkan foto"]:
    link(n, "FB story gagal", 1)
link("FB story gagal", "Lapor ke WordPress")

# ================= PINTEREST: posting =================
PIN_PREP_JS = r"""const d = $input.first().json;
const c = d.config;
if (!c.pinterest_board_id) return [];        // Pinterest dinonaktifkan
return [{ json: {
  token: c.pinterest_access_token || 'BELUM_DIHUBUNGKAN',
  base: c.pinterest_api_base,
  pin: {
    board_id: c.pinterest_board_id,
    title: d.pinterest_title,
    description: d.pinterest_description,
    link: d.url,
    alt_text: d.title.slice(0, 500),
    media_source: media(),
  },
}}];

function media() {
  const cover = d.pinterest_image_url || d.image_url;
  const slides = d.pin_carousel ? (d.carousel || []).slice(0, 4) : [];
  if (!slides.length) return { source_type: 'image_url', url: cover };
  // Carousel pin: 2–5 kartu (sampul + maks 4 poin), tiap kartu bisa diberi judul & link sendiri.
  const items = [{ url: cover, title: d.pinterest_title.slice(0, 100), link: d.url }]
    .concat(slides.map(s => ({ url: s.url, title: String(s.title || '').slice(0, 100), link: d.url })));
  return { source_type: 'multiple_image_urls', items };
}"""
code("Pinterest: siapkan pin", PIN_PREP_JS, [1200, 980])
link("Mode: Pinterest?", "Pinterest: siapkan pin")
http("Pinterest: buat pin", "POST", "={{ $json.base }}/pins", [1440, 980],
     headers=[("Authorization", "=Bearer {{ $json.token }}")],
     json_body="={{ JSON.stringify($json.pin) }}", retry=(2, 5000), on_error="continueErrorOutput")
link("Pinterest: siapkan pin", "Pinterest: buat pin")
code("Pinterest sukses", r"""const d = $('Ambil caption').first().json;
const j = $input.first().json;
return [{ json: {
  callback_url: d.callback_url, secret: d.config.secret,
  report: { post_id: d.post_id, platform: 'pinterest', status: 'success',
            message: 'Pin dibuat di Pinterest', url: j.id ? 'https://www.pinterest.com/pin/' + j.id + '/' : '' },
}}];""", [1680, 940])
link("Pinterest: buat pin", "Pinterest sukses", 0)
code("Pinterest gagal", r"""const d = $('Ambil caption').first().json;
const j = $input.first().json || {};
const e = j.error || {};
let msg = String(e.description || e.message || JSON.stringify(j)).slice(0, 220);
if (/401|authoriz|token/i.test(msg)) msg += ' (hubungkan ulang: buka n8n.thomm.my.id/webhook/pinterest)';
return [{ json: {
  callback_url: d.callback_url, secret: d.config.secret,
  report: { post_id: d.post_id, platform: 'pinterest', status: 'error',
            message: 'Gagal posting ke Pinterest: ' + msg, url: '' },
}}];""", [1680, 1080])
link("Pinterest: buat pin", "Pinterest gagal", 1)
link("Pinterest sukses", "Lapor ke WordPress")
link("Pinterest gagal", "Lapor ke WordPress")

# ================= PINTEREST: refresh token (rotasi) =================
code("Pinterest: siapkan refresh", r"""const c = $input.first().json.config;
if (!c.pinterest_refresh_token) return [];
const raw = c.pinterest_app_id + ':' + c.pinterest_app_secret;
const b64 = typeof Buffer !== 'undefined' ? Buffer.from(raw).toString('base64') : btoa(raw);
return [{ json: { base: c.pinterest_api_base, basic: 'Basic ' + b64, refresh_token: c.pinterest_refresh_token } }];""", [720, 1460])
link("Jalur refresh token?", "Pinterest: siapkan refresh")
http("Refresh token Pinterest", "POST", "={{ $json.base }}/oauth/token", [960, 1460],
     headers=[("Authorization", "={{ $json.basic }}")],
     body_form=[("grant_type", "refresh_token"), ("refresh_token", "={{ $json.refresh_token }}")],
     on_error="continueRegularOutput", always=True, retry=(3, 5000))
link("Pinterest: siapkan refresh", "Refresh token Pinterest")
code("Pinterest: simpan token refresh", r"""const store = $getWorkflowStaticData('global');
const j = $input.first().json;
if (!j.access_token) return [{ json: { pinterest: 'GAGAL refresh: ' + JSON.stringify(j).slice(0, 200) } }];
store.pinterest_access_token = j.access_token;
if (j.refresh_token) store.pinterest_refresh_token = j.refresh_token;   // Pinterest merotasi refresh token
return [{ json: { pinterest: 'token diperbarui' } }];""", [1200, 1460])
link("Refresh token Pinterest", "Pinterest: simpan token refresh")

# ================= PINTEREST: hubungkan akun (OAuth) =================
add("Webhook Pinterest (hubungkan)", "n8n-nodes-base.webhook", 2,
    {"httpMethod": "GET", "path": "pinterest", "responseMode": "responseNode", "options": {}},
    [0, 1700], webhookId=nid())
link("Webhook Pinterest (hubungkan)", "⚙️ CONFIG")

PIN_OAUTH_JS = r"""const it = $input.first().json;
if (it.trigger !== 'pinterest') return [];
const c = it.config, q = it.query || {};
const store = $getWorkflowStaticData('global');
const page = (title, body) => `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>${title}</title><body style="font-family:system-ui,sans-serif;max-width:640px;margin:40px auto;padding:0 16px;line-height:1.5">
<h2>${title}</h2>${body}</body>`;

if (q.error) {
  return [{ json: { mode: 'html', html: page('Pinterest batal dihubungkan', `<p>${String(q.error_description || q.error)}</p><p><a href="?">Coba lagi</a></p>`) } }];
}
if (!q.code) {
  const state = Math.random().toString(36).slice(2) + Date.now().toString(36);
  store.pinterest_state = state;
  const url = 'https://www.pinterest.com/oauth/?' + new URLSearchParams({
    client_id: c.pinterest_app_id,
    redirect_uri: c.pinterest_redirect_uri,
    response_type: 'code',
    scope: 'boards:read,boards:write,pins:read,pins:write,user_accounts:read',
    state,
  }).toString();
  return [{ json: { mode: 'html', html: page('Hubungkan Pinterest ke GwiGwi',
    `<p>Klik tombol di bawah, login ke akun Pinterest GwiGwi, lalu izinkan aksesnya.</p>
     <p><a href="${url}" style="display:inline-block;background:#e60023;color:#fff;padding:12px 20px;border-radius:24px;text-decoration:none;font-weight:600">Hubungkan Pinterest</a></p>`) } }];
}
if (!store.pinterest_state || q.state !== store.pinterest_state) {
  return [{ json: { mode: 'html', html: page('Sesi tidak valid', '<p>State tidak cocok. <a href="?">Ulangi dari awal</a>.</p>') } }];
}
const raw = c.pinterest_app_id + ':' + c.pinterest_app_secret;
const b64 = typeof Buffer !== 'undefined' ? Buffer.from(raw).toString('base64') : btoa(raw);
return [{ json: { mode: 'exchange', code: q.code, base: c.pinterest_api_base, basic: 'Basic ' + b64, redirect_uri: c.pinterest_redirect_uri } }];"""
code("Pinterest: hubungkan / callback", PIN_OAUTH_JS, [240, 1700])
link("Siapkan config", "Pinterest: hubungkan / callback")

code("Mode halaman?", r"""const j = $input.first().json;
return j.mode === 'html' ? [{ json: { html: j.html } }] : [];""", [480, 1640])
code("Mode tukar code?", r"""const j = $input.first().json;
return j.mode === 'exchange' ? [{ json: j }] : [];""", [480, 1780])
link("Pinterest: hubungkan / callback", "Mode halaman?")
link("Pinterest: hubungkan / callback", "Mode tukar code?")

http("Pinterest: tukar code", "POST", "={{ $json.base }}/oauth/token", [720, 1780],
     headers=[("Authorization", "={{ $json.basic }}")],
     body_form=[("grant_type", "authorization_code"), ("code", "={{ $json.code }}"), ("redirect_uri", "={{ $json.redirect_uri }}")],
     on_error="continueErrorOutput")
link("Mode tukar code?", "Pinterest: tukar code")
http("Pinterest: daftar board", "GET", "={{ $('Mode tukar code?').first().json.base }}/boards", [960, 1740],
     query=[("page_size", "100")], headers=[("Authorization", "=Bearer {{ $json.access_token }}")],
     on_error="continueRegularOutput", always=True)
link("Pinterest: tukar code", "Pinterest: daftar board", 0)
code("Pinterest: simpan token", r"""const store = $getWorkflowStaticData('global');
const t = $('Pinterest: tukar code').first().json;
store.pinterest_access_token = t.access_token;
store.pinterest_refresh_token = t.refresh_token;
delete store.pinterest_state;
const boards = ($input.first().json.items || []);
const rows = boards.length
  ? boards.map(b => `<tr><td style="padding:6px 12px;border-bottom:1px solid #eee">${b.name}</td><td style="padding:6px 12px;border-bottom:1px solid #eee"><code>${b.id}</code></td></tr>`).join('')
  : '<tr><td colspan="2">Belum ada board. Buat board dulu di Pinterest, lalu buka halaman ini lagi.</td></tr>';
const html = `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pinterest tersambung</title>
<body style="font-family:system-ui,sans-serif;max-width:640px;margin:40px auto;padding:0 16px;line-height:1.5">
<h2>✅ Pinterest tersambung</h2>
<p>Token disimpan di n8n dan akan diperbarui otomatis tiap 7 hari.</p>
<p>Salin <b>ID board</b> tujuan ke <code>pinterest_board_id</code> di node ⚙️ CONFIG:</p>
<table style="border-collapse:collapse">${rows}</table></body>`;
return [{ json: { html } }];""", [1200, 1740])
link("Pinterest: daftar board", "Pinterest: simpan token")
code("Pinterest: gagal tukar", r"""const j = $input.first().json || {};
const msg = String((j.error && (j.error.description || j.error.message)) || JSON.stringify(j)).slice(0, 400);
return [{ json: { html: `<!doctype html><meta charset="utf-8"><body style="font-family:system-ui,sans-serif;max-width:640px;margin:40px auto"><h2>❌ Gagal menghubungkan Pinterest</h2><p>${msg}</p><p>Cek App ID, App secret, dan Redirect URI di Pinterest Developer harus persis: <code>https://n8n.thomm.my.id/webhook/pinterest</code>.</p><p><a href="?">Coba lagi</a></p></body>` } }];""", [960, 1860])
link("Pinterest: tukar code", "Pinterest: gagal tukar", 1)

add("Balas ke browser", "n8n-nodes-base.respondToWebhook", 1.1,
    {"respondWith": "text", "responseBody": "={{ $json.html }}",
     "options": {"responseHeaders": {"entries": [{"name": "Content-Type", "value": "text/html; charset=utf-8"}]}}},
    [1440, 1720])
for n in ["Mode halaman?", "Pinterest: simpan token", "Pinterest: gagal tukar"]:
    link(n, "Balas ke browser")

# Sticky notes
nodes.append({"parameters": {"content": "## GwiGwi Auto Post v" + WORKFLOW_VERSION + "\n1. Isi node **⚙️ CONFIG** (tidak ditimpa saat update otomatis).\n2. Klik **Publish / Activate**.\n3. Salin *Production URL* node Webhook ke WordPress → Settings → GwiGwi Social Card.\n\nToken Threads & Pinterest diperbarui otomatis tiap 7 hari (jalur bawah). Hubungkan Pinterest: buka /webhook/pinterest. Mode feed/story diatur di plugin WordPress. Token Instagram (Unified Login) & Page token Facebook tidak kedaluwarsa.", "height": 220, "width": 380, "color": 4},
              "id": nid(), "name": "Catatan", "type": "n8n-nodes-base.stickyNote", "typeVersion": 1, "position": [-60, 20]})

wf = {"name": "GwiGwi — Auto Post (Feed + Story) IG, FB, Threads & Pinterest", "nodes": nodes, "connections": conns,
      "settings": {"executionOrder": "v1", "saveDataErrorExecution": "all", "saveDataSuccessExecution": "all"},
      "pinData": {}, "active": False}

names = {n["name"] for n in nodes}
for a, c in conns.items():
    assert a in names, a
    for outs in c["main"]:
        for t in outs:
            assert t["node"] in names, t["node"]

json.dump(wf, open("gwigwi-n8n-workflow.json", "w"), ensure_ascii=False, indent=2)
print(len(nodes), "nodes OK")
