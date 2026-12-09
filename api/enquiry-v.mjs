import crypto from "node:crypto";
import { getConfig, readJsonBody, appendTmpRecord } from "./_lib/store.mjs";
import { sendSiteEmail } from "./_lib/mailer.mjs";

function esc(val) {
  return String(val ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

export default async function handler(req, res) {
  res.setHeader("Content-Type", "application/json; charset=utf-8");
  res.setHeader("X-Content-Type-Options", "nosniff");
  res.setHeader("Cache-Control", "no-store, no-cache, must-revalidate, max-age=0");

  if (req.method !== "POST") {
    res.status(405).json({ ok: false, error: "Method not allowed. Use POST." });
    return;
  }

  const input = await readJsonBody(req);
  if (!input || typeof input !== "object") {
    res.status(400).json({ ok: false, error: "Invalid JSON request body." });
    return;
  }

  if (String(input.website || "").trim() !== "") {
    res.status(400).json({ ok: false, error: "Invalid submission." });
    return;
  }

  const email = String(input.email || "").trim();
  const name = String(input.name || "").trim();
  const phone = String(input.phone || "").trim();
  const message = String(
    input.message || "Requesting 2027 Corporate Diaries quote schedule & branding lead times."
  ).trim();

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    res.status(422).json({ ok: false, error: "Please enter a valid work email address." });
    return;
  }

  const cfg = getConfig();
  const siteMarket = String(cfg.SITE_MARKET || "ZW").toUpperCase();
  const brandName = String(cfg.BRAND_NAME || "Indigo Prints");
  const currencyCode = String(cfg.CURRENCY_CODE || "USD").toUpperCase();
  const orderEmail = String(cfg.ORDER_EMAIL || cfg.BRAND_EMAIL || "spemediaapps@gmail.com").trim();
  const orderWhatsapp = String(cfg.ORDER_WHATSAPP || cfg.BRAND_WHATSAPP || "263776260360").replace(/\D/g, "");
  const orderWhatsappDisplay = String(cfg.ORDER_WHATSAPP_DISPLAY || "+263 77 626 0360");

  const datePart = new Date().toISOString().slice(0, 10).replace(/-/g, "");
  const enquiryRef = `ENQ-${siteMarket}-${datePart}-${crypto.randomBytes(2).toString("hex").toUpperCase()}`;

  appendTmpRecord(`indigo_enquiries_${siteMarket}.json`, {
    enquiry_ref: enquiryRef,
    site_market: siteMarket,
    brand_name: brandName,
    currency_code: currencyCode,
    created_at: new Date().toISOString(),
    email,
    name,
    phone,
    message,
  });

  const textBody = [
    `New Corporate Quote Enquiry: ${enquiryRef}`,
    `Brand: ${brandName} (${currencyCode})`,
    `Email: ${email}`,
    `Name: ${name || "Not provided"}`,
    `Phone: ${phone || "Not provided"}`,
    `Message: ${message}`,
  ].join("\n");

  const htmlBody =
    `<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;color:#18181b;line-height:1.5;">` +
    `<div style="max-width:560px;margin:0 auto;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;">` +
    `<div style="background:#55007f;color:#ffffff;padding:18px 22px;">` +
    `<h2 style="margin:0;font-size:18px;">${esc(brandName)} — Enquiry ${esc(enquiryRef)}</h2></div>` +
    `<div style="padding:18px 22px;">` +
    `<p><strong>Email:</strong> ${esc(email)}<br>` +
    `<strong>Name:</strong> ${esc(name || "Not provided")}<br>` +
    `<strong>Phone:</strong> ${esc(phone || "Not provided")}<br>` +
    `<strong>Currency:</strong> ${esc(currencyCode)}</p>` +
    `<p><strong>Message:</strong><br>${esc(message)}</p>` +
    `</div></div></body></html>`;

  const mailRes = await sendSiteEmail({
    to: orderEmail,
    subject: `[${brandName}] Quote Request ${enquiryRef}`,
    htmlBody,
    textBody,
    replyTo: email,
  });

  const whatsappUrl = `https://wa.me/${orderWhatsapp}?text=${encodeURIComponent(
    `Hello ${brandName}, I submitted quote enquiry ${enquiryRef} (${email}) for 2027 Corporate Diaries (${currencyCode}).`
  )}`;

  res.status(200).json({
    ok: true,
    enquiry_ref: enquiryRef,
    email_status: mailRes.transport,
    order_email: orderEmail,
    whatsapp_url: whatsappUrl,
    whatsapp_display: orderWhatsappDisplay,
    message: `Enquiry ${enquiryRef} received and sent to ${orderEmail}.`,
  });
}
