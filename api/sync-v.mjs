import crypto from "node:crypto";
import { getConfig, runPriceSync } from "./_lib/store.mjs";

export default async function handler(req, res) {
  res.setHeader("Content-Type", "application/json; charset=utf-8");
  res.setHeader("Cache-Control", "no-store, no-cache, must-revalidate, max-age=0");

  const cfg = getConfig();
  const secret = String(cfg.SYNC_SECRET || "").trim();
  if (secret) {
    const provided = String(req.headers["x-sync-secret"] || req.query?.secret || "");
    const a = Buffer.from(secret);
    const b = Buffer.from(provided);
    if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) {
      res.status(403).json({ ok: false, error: "Invalid sync secret." });
      return;
    }
  }

  try {
    const result = await runPriceSync(true);
    res.status(200).json(result);
  } catch (err) {
    res.status(500).json({ ok: false, error: `Sync execution failed: ${err?.message || "Unknown"}` });
  }
}
