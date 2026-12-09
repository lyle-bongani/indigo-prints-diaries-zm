import { buildPublicPayload } from "./_lib/store.mjs";

export default async function handler(req, res) {
  res.setHeader("Content-Type", "application/json; charset=utf-8");
  res.setHeader("Cache-Control", "no-store, no-cache, must-revalidate, max-age=0");
  try {
    const payload = await buildPublicPayload(true);
    res.status(200).json(payload);
  } catch {
    res.status(500).json({ ok: false, error: "Failed to load synced products." });
  }
}
