import crypto from "node:crypto";
import {
  getConfig,
  buildPublicPayload,
  formatPrice,
  readJsonBody,
  appendTmpRecord,
} from "./_lib/store.mjs";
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

  const customerName = String(input.customer_name || "").trim();
  const customerEmail = String(input.customer_email || "").trim();
  const customerPhone = String(input.customer_phone || "").trim();
  const companyName = String(input.company_name || "").trim();
  const brandingMethod = String(input.branding_method || "Not specified").trim();
  const deliveryAddress = String(input.delivery_address || "").trim();
  const notes = String(input.notes || "").trim();
  const rawItems = Array.isArray(input.items) ? input.items : [];

  if (!customerName || !customerPhone || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(customerEmail)) {
    res.status(422).json({
      ok: false,
      error: "Please provide your name, a valid email address, and phone number.",
    });
    return;
  }

  if (rawItems.length === 0) {
    res.status(422).json({ ok: false, error: "Please add at least one diary to your order." });
    return;
  }

  const cfg = getConfig();
  const payload = await buildPublicPayload(false);
  const catalogMap = new Map();
  for (const prod of payload.products || []) {
    if (prod.product_code) catalogMap.set(String(prod.product_code), prod);
  }

  const currencyCode = String(payload.currency_code || "USD");
  const currencySymbol = String(payload.currency_symbol || "$");
  const currencySpace = Boolean(payload.currency_space);
  const siteMarket = String(payload.site_market || "ZW").toUpperCase();
  const brandName = String(payload.brand_name || "Indigo Prints");
  const orderEmail = String(cfg.ORDER_EMAIL || cfg.BRAND_EMAIL || "spemediaapps@gmail.com").trim();
  const orderWhatsapp = String(cfg.ORDER_WHATSAPP || cfg.BRAND_WHATSAPP || "263776260360").replace(/\D/g, "");
  const orderWhatsappDisplay = String(cfg.ORDER_WHATSAPP_DISPLAY || "+263 77 626 0360");

  const resolvedItems = [];
  let totalUnits = 0;
  let totalCartons = 0;
  let estimatedTotal = 0;
  let allPriced = true;

  for (const row of rawItems) {
    if (!row || typeof row !== "object") continue;
    const sku = String(row.product_code || "").trim();
    const qty = Math.max(1, parseInt(row.quantity, 10) || 0);
    if (!sku || !catalogMap.has(sku)) {
      res.status(422).json({ ok: false, error: `Unknown product code: ${sku}` });
      return;
    }

    const prod = catalogMap.get(sku);
    const perCarton = Math.max(1, parseInt(prod.quantity_per_carton, 10) || 1);
    const cartons = Math.ceil(qty / perCarton);
    const unitPrice = prod.retail_price !== null && prod.retail_price !== undefined ? Number(prod.retail_price) : null;
    const lineTotal = unitPrice !== null ? Math.round(unitPrice * qty * 100) / 100 : null;

    if (lineTotal !== null) {
      estimatedTotal += lineTotal;
    } else {
      allPriced = false;
    }

    totalUnits += qty;
    totalCartons += cartons;

    resolvedItems.push({
      product_code: sku,
      product_name: String(prod.product_name),
      colours: String(prod.colours || ""),
      quantity: qty,
      qty_per_carton: perCarton,
      cartons,
      unit_price: unitPrice,
      unit_price_formatted: formatPrice(unitPrice, currencySymbol, currencySpace),
      line_total: lineTotal,
      line_total_formatted: formatPrice(lineTotal, currencySymbol, currencySpace),
    });
  }

  if (resolvedItems.length === 0) {
    res.status(422).json({ ok: false, error: "No valid items found in order." });
    return;
  }

  estimatedTotal = Math.round(estimatedTotal * 100) / 100;
  const estimatedTotalFormatted =
    estimatedTotal > 0
      ? allPriced
        ? formatPrice(estimatedTotal, currencySymbol, currencySpace)
        : `${formatPrice(estimatedTotal, currencySymbol, currencySpace)} + unpriced`
      : "Quote on Confirmation";

  const datePart = new Date().toISOString().slice(0, 10).replace(/-/g, "");
  const orderRef = `IP-${siteMarket}-${datePart}-${crypto.randomBytes(2).toString("hex").toUpperCase()}`;

  appendTmpRecord(`indigo_orders_${siteMarket}.json`, {
    order_ref: orderRef,
    site_market: siteMarket,
    brand_name: brandName,
    currency_code: currencyCode,
    created_at: new Date().toISOString(),
    customer: {
      name: customerName,
      company: companyName,
      email: customerEmail,
      phone: customerPhone,
      branding_method: brandingMethod,
      delivery_address: deliveryAddress,
      notes,
    },
    items: resolvedItems,
    total_units: totalUnits,
    total_cartons: totalCartons,
    estimated_total: estimatedTotal > 0 ? estimatedTotal : null,
    estimated_total_formatted: estimatedTotalFormatted,
  });

  const itemLinesText = resolvedItems.map(
    (it, i) =>
      `${i + 1}. ${it.product_code} | ${it.product_name} (${it.colours}) | Qty: ${it.quantity} (${it.cartons} cartons) | Unit: ${it.unit_price_formatted} | Subtotal: ${it.line_total_formatted}`
  );

  const itemRowsHtml = resolvedItems
    .map(
      (it) =>
        `<tr>` +
        `<td style="padding:8px;border-bottom:1px solid #e4e4e7;">${esc(it.product_code)}</td>` +
        `<td style="padding:8px;border-bottom:1px solid #e4e4e7;">${esc(it.product_name)} (${esc(it.colours)})</td>` +
        `<td style="padding:8px;border-bottom:1px solid #e4e4e7;text-align:right;">${esc(it.quantity)}</td>` +
        `<td style="padding:8px;border-bottom:1px solid #e4e4e7;text-align:right;">${esc(it.unit_price_formatted)}</td>` +
        `<td style="padding:8px;border-bottom:1px solid #e4e4e7;text-align:right;"><strong>${esc(it.line_total_formatted)}</strong></td>` +
        `</tr>`
    )
    .join("");

  const textSummary = [
    `New Corporate Diary Order: ${orderRef}`,
    `Brand: ${brandName} (${currencyCode})`,
    `Customer: ${customerName}${companyName ? ` (${companyName})` : ""}`,
    `Email: ${customerEmail}`,
    `Phone: ${customerPhone}`,
    `Branding: ${brandingMethod}`,
    `Address: ${deliveryAddress || "Not provided"}`,
    `Notes: ${notes || "None"}`,
    "",
    "Items:",
    ...itemLinesText,
    "",
    `Total Units: ${totalUnits}`,
    `Estimated Cartons: ${totalCartons}`,
    `Estimated Total (${currencyCode}): ${estimatedTotalFormatted}`,
  ].join("\n");

  const htmlBody =
    `<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;color:#18181b;line-height:1.5;">` +
    `<div style="max-width:640px;margin:0 auto;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;">` +
    `<div style="background:#55007f;color:#ffffff;padding:20px 24px;">` +
    `<h2 style="margin:0;font-size:20px;">${esc(brandName)} — Order ${esc(orderRef)}</h2>` +
    `<p style="margin:4px 0 0;font-size:13px;opacity:0.9;">2027 Corporate Diaries Order Request (${esc(currencyCode)})</p>` +
    `</div><div style="padding:20px 24px;">` +
    `<p><strong>Customer:</strong> ${esc(customerName)}${companyName ? ` (${esc(companyName)})` : ""}<br>` +
    `<strong>Email:</strong> ${esc(customerEmail)}<br>` +
    `<strong>Phone:</strong> ${esc(customerPhone)}<br>` +
    `<strong>Branding:</strong> ${esc(brandingMethod)}<br>` +
    `<strong>Delivery Address:</strong> ${esc(deliveryAddress || "Not provided")}<br>` +
    `<strong>Notes:</strong> ${esc(notes || "None")}</p>` +
    `<table style="width:100%;border-collapse:collapse;font-size:13px;margin:16px 0;">` +
    `<thead><tr style="background:#f4f4f5;"><th style="padding:8px;text-align:left;">SKU</th><th style="padding:8px;text-align:left;">Diary</th><th style="padding:8px;text-align:right;">Qty</th><th style="padding:8px;text-align:right;">Unit</th><th style="padding:8px;text-align:right;">Subtotal</th></tr></thead>` +
    `<tbody>${itemRowsHtml}</tbody></table>` +
    `<p style="font-size:14px;"><strong>Total Units:</strong> ${esc(totalUnits)} | <strong>Estimated Cartons:</strong> ${esc(totalCartons)}<br>` +
    `<strong>Estimated Total (${esc(currencyCode)}):</strong> ${esc(estimatedTotalFormatted)}</p>` +
    `</div></div></body></html>`;

  const adminMail = await sendSiteEmail({
    to: orderEmail,
    subject: `[${brandName}] New Diary Order ${orderRef}`,
    htmlBody,
    textBody: textSummary,
    replyTo: customerEmail,
  });

  await sendSiteEmail({
    to: customerEmail,
    subject: `${brandName} — Order Confirmation ${orderRef}`,
    htmlBody,
    textBody: `Thank you for your order with ${brandName}.\n\n${textSummary}\n\nWhatsApp Sales: ${orderWhatsappDisplay}`,
    replyTo: orderEmail,
  });

  const waLines = [
    `Hello ${brandName}, I have submitted Diary Order ${orderRef}:`,
    `Name: ${customerName}${companyName ? ` (${companyName})` : ""}`,
    `Branding: ${brandingMethod}`,
    ...resolvedItems.map((it) => `- ${it.product_code} x ${it.quantity} (${it.line_total_formatted})`),
    `Total Units: ${totalUnits} | Est. Total (${currencyCode}): ${estimatedTotalFormatted}`,
  ];
  const whatsappUrl = `https://wa.me/${orderWhatsapp}?text=${encodeURIComponent(waLines.join("\n"))}`;

  res.status(200).json({
    ok: true,
    order_ref: orderRef,
    currency_code: currencyCode,
    total_units: totalUnits,
    total_cartons: totalCartons,
    estimated_total: estimatedTotal > 0 ? estimatedTotal : null,
    estimated_total_formatted: estimatedTotalFormatted,
    email_status: adminMail.transport,
    order_email: orderEmail,
    whatsapp_url: whatsappUrl,
    whatsapp_display: orderWhatsappDisplay,
    message: `Order ${orderRef} saved and queued for ${orderEmail}.`,
  });
}
