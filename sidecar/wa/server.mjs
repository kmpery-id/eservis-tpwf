import crypto from "node:crypto";
import fs from "node:fs";
import http from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";
import makeWASocket, {
  Browsers,
  DisconnectReason,
  fetchLatestBaileysVersion,
  jidNormalizedUser,
  useMultiFileAuthState,
} from "baileys";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const HOST = "127.0.0.1";
const PORT = Number(process.env.PORT || 3399);
const SIDECAR_TOKEN = String(process.env.SIDECAR_TOKEN || "");
const ENABLED = !["0", "false", "no", "off"].includes(
  String(process.env.WA_ENABLED ?? "true").trim().toLowerCase(),
);
const AUTH_DIR = process.env.WA_AUTH_DIR
  ? path.resolve(process.env.WA_AUTH_DIR)
  : path.join(__dirname, "auth");

const RECONNECT_DELAYS_MS = [2_000, 5_000, 15_000, 60_000, 300_000];
const MAX_BODY_BYTES = 64 * 1024;

function createLogger(level = "warn") {
  const noop = () => {};
  const logger = {
    level,
    trace: noop,
    debug: noop,
    info: (...args) => {
      if (level === "info") console.info("[wa-sidecar]", ...args);
    },
    warn: (...args) => console.warn("[wa-sidecar]", ...args),
    error: (...args) => console.error("[wa-sidecar]", ...args),
    fatal: (...args) => console.error("[wa-sidecar:fatal]", ...args),
    child: () => createLogger(level),
  };
  return logger;
}

const baileysLogger = createLogger("warn");

function phoneFromJid(jid) {
  if (!jid) return null;
  const normalized = jidNormalizedUser(jid);
  const digits = normalized.split("@")[0]?.split(":")[0]?.replace(/\D+/g, "") || "";
  return digits || null;
}

function timingSafeTokenEquals(actual, expected) {
  if (!expected || !actual) return false;
  const a = Buffer.from(String(actual), "utf8");
  const b = Buffer.from(String(expected), "utf8");
  if (a.length !== b.length) return false;
  return crypto.timingSafeEqual(a, b);
}

class SidecarWhatsapp {
  constructor({ enabled, authDir }) {
    this.enabled = enabled;
    this.authDir = authDir;
    this.sock = null;
    this.generation = 0;
    this.reconnectTimer = null;
    this.userInitiatedStop = false;
    this.reconnectAttempt = 0;
    this.state = enabled ? "closed" : "disabled";
    this.qr = null;
    this.linkedPhone = null;
    this.connectedSince = null;
    this.message = enabled ? null : "Sidecar WhatsApp dinonaktifkan (WA_ENABLED=false).";
  }

  getStatus() {
    const payload = { state: this.state };
    if (this.qr) payload.qr = this.qr;
    if (this.linkedPhone) payload.linkedPhone = this.linkedPhone;
    if (this.connectedSince) payload.connectedSince = this.connectedSince;
    if (this.message) payload.message = this.message;
    return payload;
  }

  hasSavedSession() {
    try {
      const raw = fs.readFileSync(path.join(this.authDir, "creds.json"), "utf8");
      const creds = JSON.parse(raw);
      return Boolean(creds?.registered || creds?.me?.id);
    } catch {
      return false;
    }
  }

  async startIfSaved() {
    if (!this.enabled) return;
    if (this.hasSavedSession()) {
      await this.connect({ resume: true });
    }
  }

  async connect({ resume = false } = {}) {
    if (!this.enabled) {
      throw Object.assign(new Error("Sidecar WhatsApp dinonaktifkan."), { statusCode: 409 });
    }

    if (!resume && (this.state === "open" || this.state === "connecting" || this.state === "qr")) {
      return this.getStatus();
    }

    this.clearReconnect();
    await this.closeSocket();

    if (!resume) {
      this.clearAuth();
      this.linkedPhone = null;
      this.connectedSince = null;
      this.reconnectAttempt = 0;
    }

    this.userInitiatedStop = false;
    this.state = "connecting";
    this.qr = null;
    this.message = null;

    fs.mkdirSync(this.authDir, { recursive: true, mode: 0o700 });
    const generation = ++this.generation;
    const { state: authState, saveCreds } = await useMultiFileAuthState(this.authDir);

    let version;
    try {
      version = (await fetchLatestBaileysVersion()).version;
    } catch {
      version = undefined;
    }

    if (generation !== this.generation) return this.getStatus();

    const sock = makeWASocket({
      auth: authState,
      version,
      browser: Browsers.macOS("Chrome"),
      logger: baileysLogger,
      markOnlineOnConnect: false,
      syncFullHistory: false,
      generateHighQualityLinkPreview: false,
      getMessage: async () => undefined,
    });
    this.sock = sock;

    sock.ev.on("creds.update", saveCreds);
    sock.ev.on("connection.update", (update) => {
      if (generation !== this.generation) return;
      void this.handleUpdate(sock, generation, update);
    });

    return this.getStatus();
  }

  async handleUpdate(sock, generation, update) {
    const registered = Boolean(sock.authState?.creds?.registered);

    if (update.qr && !registered) {
      if (generation === this.generation) {
        this.state = "qr";
        this.qr = update.qr;
        this.message = null;
      }
    }

    if (update.connection === "open") {
      this.state = "open";
      this.qr = null;
      this.linkedPhone = phoneFromJid(sock.user?.id);
      this.connectedSince = new Date().toISOString();
      this.message = null;
      this.reconnectAttempt = 0;
      console.info(`[wa-sidecar] WhatsApp terhubung (+${this.linkedPhone || "?"})`);
    }

    if (update.connection === "close") {
      const statusCode = update.lastDisconnect?.error?.output?.statusCode;
      this.sock = null;
      if (this.userInitiatedStop) return;

      if (statusCode === DisconnectReason.loggedOut) {
        this.clearAuth();
        this.state = "closed";
        this.qr = null;
        this.linkedPhone = null;
        this.connectedSince = null;
        this.reconnectAttempt = 0;
        this.message = "Perangkat dikeluarkan dari WhatsApp. Hubungkan ulang untuk melanjutkan pengiriman.";
        return;
      }

      if (statusCode === DisconnectReason.connectionReplaced) {
        this.state = "closed";
        this.qr = null;
        this.connectedSince = null;
        this.message = "Sesi WhatsApp ini dibuka di tempat lain. Klik Hubungkan untuk mengambil alih.";
        return;
      }

      if (statusCode === DisconnectReason.restartRequired) {
        await this.connect({ resume: true });
        return;
      }

      if (!registered && this.state !== "open") {
        this.clearAuth();
        this.state = "closed";
        this.qr = null;
        this.message = "Waktu penautan habis. Klik Hubungkan untuk mencoba lagi.";
        return;
      }

      this.scheduleReconnect();
    }
  }

  scheduleReconnect() {
    const attempt = this.reconnectAttempt;
    const delay = RECONNECT_DELAYS_MS[Math.min(attempt, RECONNECT_DELAYS_MS.length - 1)];
    this.reconnectAttempt = attempt + 1;
    this.state = "connecting";
    this.qr = null;
    this.message = `Koneksi terputus. Menyambung ulang dalam ${Math.round(delay / 1000)} detik...`;

    this.clearReconnect();
    this.reconnectTimer = setTimeout(() => {
      void this.connect({ resume: true }).catch((error) => {
        console.warn("[wa-sidecar] Sambung ulang gagal:", error?.message || error);
        this.scheduleReconnect();
      });
    }, delay);
  }

  async disconnect() {
    this.clearReconnect();
    this.userInitiatedStop = true;
    const sock = this.sock;
    this.sock = null;
    this.generation++;

    if (sock) {
      try {
        await sock.logout();
      } catch {
        // Sesi mungkin sudah dicabut dari HP; tetap hapus direktori auth.
      }
      try {
        sock.ev.removeAllListeners("connection.update");
        await sock.end(undefined);
      } catch {
        // Abaikan
      }
    }

    this.clearAuth();
    this.state = this.enabled ? "closed" : "disabled";
    this.qr = null;
    this.linkedPhone = null;
    this.connectedSince = null;
    this.reconnectAttempt = 0;
    this.message = "WhatsApp diputus. Sesi dihapus dari server.";

    return this.getStatus();
  }

  async send(toRaw, textRaw) {
    if (!this.enabled) {
      throw Object.assign(new Error("Sidecar WhatsApp dinonaktifkan."), { statusCode: 409 });
    }
    if (this.state !== "open" || !this.sock) {
      throw Object.assign(new Error("WhatsApp belum terhubung."), { statusCode: 503 });
    }

    const to = String(toRaw || "").replace(/\D+/g, "");
    const text = String(textRaw || "");
    if (!to.startsWith("62") || to.length < 10 || to.length > 15) {
      throw Object.assign(new Error("Format nomor tujuan harus digit 62... (10–15 digit)."), { statusCode: 400 });
    }
    if (text.trim().length === 0) {
      throw Object.assign(new Error("Teks pesan tidak boleh kosong."), { statusCode: 400 });
    }

    const lookup = await this.sock.onWhatsApp(to);
    const match = Array.isArray(lookup) ? lookup.find((item) => item?.exists) : null;
    if (!match) {
      throw Object.assign(new Error(`Nomor +${to} tidak terdaftar di WhatsApp.`), {
        statusCode: 422,
        permanent: true,
      });
    }

    const jid = match.jid || `${to}@s.whatsapp.net`;
    const sent = await this.sock.sendMessage(jid, { text });

    return { messageId: sent?.key?.id ?? null };
  }

  async shutdown() {
    this.clearReconnect();
    this.userInitiatedStop = true;
    await this.closeSocket();
  }

  async closeSocket() {
    const sock = this.sock;
    this.sock = null;
    this.generation++;
    if (!sock) return;
    try {
      sock.ev.removeAllListeners("connection.update");
      await sock.end(undefined);
    } catch {
      // Abaikan
    }
  }

  clearAuth() {
    fs.rmSync(this.authDir, { recursive: true, force: true });
  }

  clearReconnect() {
    if (this.reconnectTimer) {
      clearTimeout(this.reconnectTimer);
      this.reconnectTimer = null;
    }
  }
}

function sendJson(res, statusCode, body) {
  const payload = JSON.stringify(body);
  res.writeHead(statusCode, {
    "Content-Type": "application/json; charset=utf-8",
    "Content-Length": Buffer.byteLength(payload),
  });
  res.end(payload);
}

function readJsonBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = [];
    let total = 0;

    req.on("data", (chunk) => {
      total += chunk.length;
      if (total > MAX_BODY_BYTES) {
        reject(Object.assign(new Error("Payload terlalu besar."), { statusCode: 413 }));
        req.destroy();
        return;
      }
      chunks.push(chunk);
    });

    req.on("end", () => {
      if (chunks.length === 0) {
        resolve({});
        return;
      }
      try {
        const raw = Buffer.concat(chunks).toString("utf8");
        resolve(raw.trim() === "" ? {} : JSON.parse(raw));
      } catch {
        reject(Object.assign(new Error("Body JSON tidak valid."), { statusCode: 400 }));
      }
    });

    req.on("error", reject);
  });
}

const wa = new SidecarWhatsapp({ enabled: ENABLED, authDir: AUTH_DIR });

const server = http.createServer(async (req, res) => {
  const token = req.headers["x-sidecar-token"];
  if (!timingSafeTokenEquals(token, SIDECAR_TOKEN)) {
    sendJson(res, 401, { error: "Unauthorized" });
    return;
  }

  const url = new URL(req.url || "/", `http://${HOST}:${PORT}`);
  const method = (req.method || "GET").toUpperCase();

  try {
    if (method === "GET" && url.pathname === "/status") {
      sendJson(res, 200, wa.getStatus());
      return;
    }

    if (method === "POST" && url.pathname === "/connect") {
      const status = await wa.connect({ resume: false });
      sendJson(res, 200, status);
      return;
    }

    if (method === "POST" && url.pathname === "/disconnect") {
      const status = await wa.disconnect();
      sendJson(res, 200, status);
      return;
    }

    if (method === "POST" && url.pathname === "/send") {
      const body = await readJsonBody(req);
      const result = await wa.send(body?.to, body?.text);
      sendJson(res, 200, result);
      return;
    }

    sendJson(res, 404, { error: "Endpoint tidak ditemukan." });
  } catch (error) {
    const statusCode = Number(error?.statusCode) || 500;
    const responseBody = { error: error?.message || "Kesalahan internal sidecar." };
    if (error?.permanent) responseBody.permanent = true;
    sendJson(res, statusCode, responseBody);
  }
});

let shuttingDown = false;
async function shutdown(signal) {
  if (shuttingDown) return;
  shuttingDown = true;
  console.info(`[wa-sidecar] Menutup sidecar (${signal})...`);
  await wa.shutdown();
  server.close(() => process.exit(0));
}

process.once("SIGINT", () => void shutdown("SIGINT"));
process.once("SIGTERM", () => void shutdown("SIGTERM"));

if (!SIDECAR_TOKEN) {
  console.warn("[wa-sidecar] PERINGATAN: SIDECAR_TOKEN kosong — semua permintaan HTTP akan ditolak (401).");
}

server.listen(PORT, HOST, () => {
  console.info(`[wa-sidecar] Mendengarkan di http://${HOST}:${PORT}`);
  wa.startIfSaved().catch((error) => {
    console.warn("[wa-sidecar] Gagal menyambung ulang sesi tersimpan:", error?.message || error);
  });
});
