import fs from "node:fs";
import crypto from "node:crypto";
import { SEED_DATA } from "./products_seed.mjs";
import { MARKET_DEFAULTS } from "./market_defaults.mjs";

export function getConfig() {
  const cfg = { ...MARKET_DEFAULTS };
  for (const [k, v] of Object.entries(process.env)) {
    if (v !== undefined && v !== "") {
      cfg[k] = String(v);
    }
  }
  return cfg;
}

export function cfgBool(cfg, key, fallback = false) {
  const val = cfg[key];
  if (val === undefined || val === "") return fallback;
  return ["1", "true", "yes", "on"].includes(String(val).toLowerCase());
}

export function cfgFloat(cfg, key, fallback = 0) {
  const n = Number(cfg[key]);
  return Number.isFinite(n) ? n : fallback;
}

export function cfgInt(cfg, key, fallback = 0) {
  const n = parseInt(cfg[key], 10);
  return Number.isFinite(n) ? n : fallback;
}

function readTmpJson(filePath, fallback = null) {
  try {
    if (fs.existsSync(filePath)) {
      return JSON.parse(fs.readFileSync(filePath, "utf8"));
    }
  } catch {
    // Ignore corrupt cache in /tmp
  }
  return fallback;
}

function writeTmpJson(filePath, data) {
  try {
    const tmp = `${filePath}.tmp.${process.pid}`;
    fs.writeFileSync(tmp, JSON.stringify(data, null, 2) + "\n", "utf8");
    fs.renameSync(tmp, filePath);
  } catch {
    // Ignore read-only errors if any
  }
}

export function calculateRetailPrice(baseZar, fxRate, markupPercent) {
  if (baseZar === null || baseZar === undefined || !(baseZar > 0)) return null;
  const converted = baseZar * fxRate;
  const markedUp = converted * (1 + markupPercent / 100);
  return Math.round(markedUp * 100) / 100;
}

export function formatPrice(amount, symbol, space) {
  if (amount === null || amount === undefined || !Number.isFinite(Number(amount))) {
    return "Request Quote";
  }
  const formatted = Number(amount).toLocaleString("en-US", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  return `${symbol}${space ? " " : ""}${formatted}`;
}

export async function getFxRate(cfg) {
  const currencyCode = String(cfg.CURRENCY_CODE || "USD").toUpperCase();
  const fallbackRate =
    currencyCode === "ZMW"
      ? cfgFloat(cfg, "FX_ZAR_TO_ZMW", 1.21898)
      : cfgFloat(cfg, "FX_ZAR_TO_USD", 0.057373);

  const autoSync = cfgBool(cfg, "FX_AUTO_SYNC", true);
  const apiUrl = cfg.FX_API_URL || "https://open.er-api.com/v6/latest/ZAR";
  const cachePath = "/tmp/indigo_fx_cache.json";
  const ttlMs = 6 * 3600 * 1000;

  if (!autoSync) {
    return {
      currency_code: currencyCode,
      rate: fallbackRate,
      source: "env_static",
      updated_at: new Date().toISOString(),
    };
  }

  const cached = readTmpJson(cachePath);
  if (cached && cached.fetched_ts && cached.rates && cached.rates[currencyCode]) {
    if (Date.now() - Number(cached.fetched_ts) < ttlMs) {
      return {
        currency_code: currencyCode,
        rate: Number(cached.rates[currencyCode]),
        source: "fx_cache",
        updated_at: cached.updated_at || new Date(cached.fetched_ts).toISOString(),
      };
    }
  }

  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 7000);
    const res = await fetch(apiUrl, {
      headers: { "User-Agent": "IndigoPrintsSync/1.0" },
      signal: controller.signal,
    });
    clearTimeout(timer);
    if (res.ok) {
      const decoded = await res.json();
      if (decoded && decoded.rates && decoded.rates[currencyCode]) {
        const cachePayload = {
          fetched_ts: Date.now(),
          updated_at: decoded.time_last_update_utc || new Date().toISOString(),
          rates: {
            USD: Number(decoded.rates.USD || cfgFloat(cfg, "FX_ZAR_TO_USD", 0.057373)),
            ZMW: Number(decoded.rates.ZMW || cfgFloat(cfg, "FX_ZAR_TO_ZMW", 1.21898)),
          },
        };
        writeTmpJson(cachePath, cachePayload);
        return {
          currency_code: currencyCode,
          rate: Number(decoded.rates[currencyCode]),
          source: "live_api",
          updated_at: cachePayload.updated_at,
        };
      }
    }
  } catch {
    // Fall through to stale cache or fallback
  }

  if (cached && cached.rates && cached.rates[currencyCode]) {
    return {
      currency_code: currencyCode,
      rate: Number(cached.rates[currencyCode]),
      source: "fx_stale_cache",
      updated_at: cached.updated_at || new Date().toISOString(),
    };
  }

  return {
    currency_code: currencyCode,
    rate: fallbackRate,
    source: "env_fallback",
    updated_at: new Date().toISOString(),
  };
}

function collectCookies(res, jar) {
  if (typeof res.headers.getSetCookie === "function") {
    for (const sc of res.headers.getSetCookie()) {
      const eq = sc.indexOf("=");
      if (eq > 0) {
        const name = sc.slice(0, eq).trim();
        const val = sc.slice(eq + 1).split(";")[0].trim();
        jar.set(name, val);
      }
    }
  }
}

function formatCookieHeader(jar) {
  return Array.from(jar.entries())
    .map(([k, v]) => `${k}=${v}`)
    .join("; ");
}

async function fetchWithCookies(url, jar, options = {}, maxRedirects = 5) {
  let currentUrl = url;
  let method = options.method || "GET";
  let body = options.body;
  let contentType = options.contentType;

  for (let hop = 0; hop <= maxRedirects; hop++) {
    const headers = {
      "User-Agent":
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
    };
    const cookieStr = formatCookieHeader(jar);
    if (cookieStr) headers["Cookie"] = cookieStr;
    if (contentType) headers["Content-Type"] = contentType;

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);
    const res = await fetch(currentUrl, {
      method,
      headers,
      body,
      redirect: "manual",
      signal: controller.signal,
    });
    clearTimeout(timer);
    collectCookies(res, jar);

    if (res.status >= 300 && res.status < 400 && res.headers.get("location")) {
      currentUrl = new URL(res.headers.get("location"), currentUrl).toString();
      method = "GET";
      body = undefined;
      contentType = undefined;
      continue;
    }

    const text = await res.text();
    return { ok: res.ok, status: res.status, text };
  }
  throw new Error("Too many redirects");
}

function stripTags(html) {
  return String(html || "")
    .replace(/&nbsp;/gi, " ")
    .replace(/<[^>]+>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
}

function extractZarPrice(text) {
  if (!text || /Please Login for Price/i.test(text)) return null;
  const m = text.match(/R\s*([0-9][0-9,\s]*(?:\.[0-9]{1,2})?)/i);
  if (!m) return null;
  const num = Number(m[1].replace(/[,\s]/g, ""));
  return Number.isFinite(num) && num > 0 ? Math.round(num * 100) / 100 : null;
}

export async function fetchTogLiveData(cfg) {
  const email = String(cfg.TOG_EMAIL || "").trim();
  const password = String(cfg.TOG_PASSWORD || "").trim();
  const categoryUrl =
    cfg.TOG_CATEGORY_URL ||
    "https://www.tradeonlygifts.co.za/search.do?keywords=&price=allprice&mainCat=40";

  if (!email || !password) {
    return {
      status: "credentials_required",
      message: "Add TOG_EMAIL and TOG_PASSWORD in Vercel Environment Variables to pull live Trade Only Gifts wholesale prices.",
      items: {},
    };
  }

  try {
    const jar = new Map();
    const initRes = await fetchWithCookies(categoryUrl, jar);
    if (!initRes.ok) {
      return {
        status: "network_error",
        message: `Unable to reach Trade Only Gifts (HTTP ${initRes.status}).`,
        items: {},
      };
    }

    const formBody = new URLSearchParams({
      email,
      password,
      page: "products.jsp",
    }).toString();

    const loginRes = await fetchWithCookies(
      "https://www.tradeonlygifts.co.za/login.do",
      jar,
      {
        method: "POST",
        body: formBody,
        contentType: "application/x-www-form-urlencoded",
      }
    );
    if (!loginRes.ok) {
      return {
        status: "network_error",
        message: `Trade Only Gifts login request failed (HTTP ${loginRes.status}).`,
        items: {},
      };
    }

    const catRes = await fetchWithCookies(categoryUrl, jar);
    if (!catRes.ok) {
      return {
        status: "network_error",
        message: `Failed to load Trade Only Gifts category (HTTP ${catRes.status}).`,
        items: {},
      };
    }

    const html = catRes.text;
    const cardChunks = html.split('<div class="col-sm-3 border border-secondary rounded">').slice(1);
    if (cardChunks.length === 0) {
      return {
        status: "parse_error",
        message: "No product cards found in Trade Only Gifts response.",
        items: {},
      };
    }

    const items = {};
    let loginPrompts = 0;
    let pricedCount = 0;

    for (const rawChunk of cardChunks) {
      const chunk = rawChunk.split("<!-- end of div col -->")[0] || rawChunk;
      const codeMatch = chunk.match(/<span class="bg-info[^"]*">([^<]+)<\/span>/i);
      const code = codeMatch ? stripTags(codeMatch[1]) : "";
      if (!code) continue;

      const textOnly = stripTags(chunk);
      if (/Please Login for Price/i.test(textOnly)) loginPrompts++;

      let availableStock = null;
      const stockMatch = textOnly.match(/Available Stock:\s*([0-9,]+)/i);
      if (stockMatch) {
        availableStock = parseInt(stockMatch[1].replace(/,/g, ""), 10);
      }

      let stockArriving = "N/A";
      const arrMatch = textOnly.match(/Stock Arriving:\s*(.+?)(?:Please Login|R\s*[0-9]|View Details|$)/i);
      if (arrMatch && arrMatch[1].trim()) {
        stockArriving = arrMatch[1].trim();
      }

      const priceZar = extractZarPrice(textOnly);
      if (priceZar !== null) pricedCount++;

      items[code] = {
        available_stock: availableStock,
        stock_arriving: stockArriving,
        base_price_zar: priceZar,
      };
    }

    const total = Object.keys(items).length;
    if (pricedCount === 0 && loginPrompts >= total && total > 0) {
      return {
        status: "auth_failed",
        message: "Trade Only Gifts login failed (check TOG_EMAIL and TOG_PASSWORD). Previous prices preserved.",
        items: {},
      };
    }

    return {
      status: "synced",
      message: `Synced ${total} products (${pricedCount} with live ZAR pricing).`,
      items,
    };
  } catch (err) {
    return {
      status: "network_error",
      message: `Sync error: ${err?.message || "Unknown network error"}`,
      items: {},
    };
  }
}

function loadEnvOverrides(cfg) {
  try {
    if (cfg.BASE_PRICES_JSON) {
      const parsed = JSON.parse(cfg.BASE_PRICES_JSON);
      if (parsed && typeof parsed === "object") {
        const out = {};
        for (const [k, v] of Object.entries(parsed)) {
          const n = Number(v);
          if (Number.isFinite(n) && n > 0) out[k] = n;
        }
        return out;
      }
    }
  } catch {
    // Ignore invalid BASE_PRICES_JSON
  }
  return {};
}

export function stripSensitiveFields(payload) {
  const {
    markup_percent,
    fx_rate,
    fx_source,
    fx_updated_at,
    sync_status,
    sync_message,
    priced_count,
    changes_count,
    ...restTop
  } = payload;
  return {
    ...restTop,
    products: (payload.products || []).map((p) => {
      const {
        base_price_zar,
        price_changed,
        previous_retail_price,
        previous_retail_price_formatted,
        price_delta_percent,
        price_changed_at,
        ...restProd
      } = p;
      return restProd;
    }),
  };
}

export async function runPriceSync(force = false, mockLiveMap = null) {
  const cfg = getConfig();
  const market = String(cfg.SITE_MARKET || "ZW").toUpperCase();
  const syncedPath = `/tmp/indigo_synced_${market}.json`;
  const changesPath = `/tmp/indigo_changes_${market}.json`;

  const prevSynced = readTmpJson(syncedPath);
  const prevMap = {};
  if (prevSynced && Array.isArray(prevSynced.products)) {
    for (const pp of prevSynced.products) {
      if (pp.product_code) prevMap[pp.product_code] = pp;
    }
  }

  let changesLog = readTmpJson(changesPath, []);
  if (!Array.isArray(changesLog)) changesLog = [];

  const fxInfo = await getFxRate(cfg);
  const fxRate = Number(fxInfo.rate);
  const currencyCode = fxInfo.currency_code;
  const currencySymbol = cfg.CURRENCY_SYMBOL || "$";
  const currencySpace = cfgBool(cfg, "CURRENCY_SPACE", false);
  const markupPercent = cfgFloat(cfg, "MARKUP_PERCENT", 100);
  const overrides = loadEnvOverrides(cfg);

  const liveResult =
    mockLiveMap !== null
      ? { status: "synced", message: "Synced using provided price map.", items: mockLiveMap }
      : await fetchTogLiveData(cfg);

  const liveItems = liveResult.items || {};
  let syncStatus = liveResult.status || "error";
  let syncMessage = liveResult.message || "";
  const nowIso = new Date().toISOString();

  const newProducts = [];
  let changesDetected = 0;
  let pricedCount = 0;
  const versionBasis = {
    currency_code: currencyCode,
    fx_rate: fxRate,
    markup_percent: markupPercent,
    items: [],
  };

  for (const prod of SEED_DATA.products || []) {
    const code = String(prod.product_code);
    const live = liveItems[code] || null;
    const prev = prevMap[code] || null;

    let availableStock = Number(prod.available_stock || 0);
    if (live && live.available_stock !== null && live.available_stock !== undefined) {
      availableStock = Number(live.available_stock);
    } else if (prev && prev.available_stock !== undefined && syncStatus === "auth_failed") {
      availableStock = Number(prev.available_stock);
    }

    let stockArriving = String(prod.stock_arriving || "N/A");
    if (live && live.stock_arriving) {
      stockArriving = String(live.stock_arriving);
    }

    let baseZar = null;
    if (live && live.base_price_zar !== null && live.base_price_zar !== undefined) {
      baseZar = Number(live.base_price_zar);
    } else if (overrides[code] !== undefined) {
      baseZar = Number(overrides[code]);
    } else if (prev && prev.base_price_zar !== null && prev.base_price_zar !== undefined && syncStatus !== "synced") {
      baseZar = Number(prev.base_price_zar);
    } else if (prod.base_price_zar !== null && prod.base_price_zar !== undefined && Number(prod.base_price_zar) > 0) {
      baseZar = Number(prod.base_price_zar);
    }

    const retailPrice = calculateRetailPrice(baseZar, fxRate, markupPercent);
    const retailFormatted = formatPrice(retailPrice, currencySymbol, currencySpace);
    if (retailPrice !== null) pricedCount++;

    let priceChanged = false;
    let prevRetail = null;
    let prevRetailFormatted = null;
    let deltaPercent = null;
    let changedAt = null;

    if (prev && prev.retail_price !== null && prev.retail_price !== undefined && retailPrice !== null) {
      const oldRetail = Number(prev.retail_price);
      if (Math.abs(retailPrice - oldRetail) >= 0.01) {
        priceChanged = true;
        prevRetail = oldRetail;
        prevRetailFormatted = formatPrice(oldRetail, currencySymbol, currencySpace);
        deltaPercent = oldRetail > 0 ? Math.round(((retailPrice - oldRetail) / oldRetail) * 10000) / 100 : null;
        changedAt = nowIso;
        changesDetected++;

        changesLog.push({
          product_code: code,
          product_name: prod.product_name,
          currency_code: currencyCode,
          previous_retail_price: oldRetail,
          new_retail_price: retailPrice,
          delta_percent: deltaPercent,
          detected_at: nowIso,
        });
      }
    }

    newProducts.push({
      ...prod,
      price: retailFormatted,
      available_stock: availableStock,
      available_stock_raw: `${availableStock} item(s)`,
      in_stock: availableStock > 0,
      stock_arriving: stockArriving,
      base_price_zar: baseZar,
      retail_price: retailPrice,
      retail_price_formatted: retailFormatted,
      price_changed: priceChanged,
      previous_retail_price: prevRetail,
      previous_retail_price_formatted: prevRetailFormatted,
      price_delta_percent: deltaPercent,
      price_changed_at: changedAt,
      currency_code: currencyCode,
      currency_symbol: currencySymbol,
    });

    versionBasis.items.push({ c: code, p: retailPrice, s: availableStock });
  }

  if (changesLog.length > 200) {
    changesLog = changesLog.slice(-200);
  }
  writeTmpJson(changesPath, changesLog);

  if (syncStatus === "credentials_required" && pricedCount > 0) {
    syncStatus = "override_active";
    syncMessage = `Using configured base prices (${pricedCount}/${newProducts.length} priced) with ${markupPercent}% markup.`;
  }

  const dataVersion = crypto
    .createHash("sha256")
    .update(JSON.stringify(versionBasis))
    .digest("hex")
    .slice(0, 16);

  const syncedPayload = {
    site_market: market,
    site_name: cfg.SITE_NAME,
    brand_name: cfg.BRAND_NAME,
    brand_short_name: cfg.BRAND_SHORT_NAME,
    brand_main_url: cfg.BRAND_MAIN_URL,
    brand_catalogue_url: cfg.BRAND_CATALOGUE_URL,
    brand_announcement: cfg.BRAND_ANNOUNCEMENT,
    site_region_label: cfg.SITE_REGION_LABEL,
    site_stock_label: cfg.SITE_STOCK_LABEL,
    brand_hero_subtitle: cfg.BRAND_HERO_SUBTITLE,
    brand_footer_desc: cfg.BRAND_FOOTER_DESC,
    brand_address: cfg.BRAND_ADDRESS,
    brand_phone: cfg.BRAND_PHONE,
    brand_whatsapp: cfg.BRAND_WHATSAPP,
    brand_email: cfg.BRAND_EMAIL,
    order_email: cfg.ORDER_EMAIL,
    order_whatsapp: cfg.ORDER_WHATSAPP,
    order_whatsapp_display: cfg.ORDER_WHATSAPP_DISPLAY,
    brand_hours: cfg.BRAND_HOURS,
    brand_currency_note: cfg.BRAND_CURRENCY_NOTE,
    brand_copyright: cfg.BRAND_COPYRIGHT,
    currency_code: currencyCode,
    currency_symbol: currencySymbol,
    currency_space: currencySpace,
    markup_percent: markupPercent,
    fx_rate: fxRate,
    fx_source: fxInfo.source,
    fx_updated_at: fxInfo.updated_at,
    sync_status: syncStatus,
    sync_message: syncMessage,
    priced_count: pricedCount,
    changes_count: changesDetected,
    last_synced_at: nowIso,
    last_synced_ts: Math.floor(Date.now() / 1000),
    data_version: dataVersion,
    source_url: SEED_DATA.source_url || cfg.TOG_CATEGORY_URL,
    category: SEED_DATA.category || "Diaries",
    scraped_count: newProducts.length,
    products: newProducts,
  };

  writeTmpJson(syncedPath, syncedPayload);

  return {
    ok: true,
    sync_status: syncStatus,
    sync_message: syncMessage,
    fx_rate: fxRate,
    fx_source: fxInfo.source,
    markup_percent: markupPercent,
    updated_count: newProducts.length,
    priced_count: pricedCount,
    changes_count: changesDetected,
    last_synced_at: nowIso,
    data_version: dataVersion,
    payload: stripSensitiveFields(syncedPayload),
  };
}

export async function buildPublicPayload(autoSync = true) {
  const cfg = getConfig();
  const market = String(cfg.SITE_MARKET || "ZW").toUpperCase();
  const syncedPath = `/tmp/indigo_synced_${market}.json`;
  const synced = readTmpJson(syncedPath);

  const intervalSec = Math.max(1, cfgInt(cfg, "SYNC_INTERVAL_MINUTES", 15)) * 60;
  const hasCreds = Boolean(String(cfg.TOG_EMAIL || "").trim() && String(cfg.TOG_PASSWORD || "").trim());
  const isMissing = !synced;
  const isStale =
    synced &&
    synced.last_synced_ts &&
    Math.floor(Date.now() / 1000) - Number(synced.last_synced_ts) >= intervalSec;

  if (isMissing || (autoSync && hasCreds && isStale)) {
    const res = await runPriceSync(false);
    return res.payload;
  }

  return stripSensitiveFields(synced);
}

export async function readJsonBody(req) {
  if (req.body && typeof req.body === "object") return req.body;
  if (typeof req.body === "string") {
    try {
      return JSON.parse(req.body);
    } catch {
      return null;
    }
  }
  const chunks = [];
  for await (const chunk of req) {
    chunks.push(typeof chunk === "string" ? Buffer.from(chunk) : chunk);
  }
  const raw = Buffer.concat(chunks).toString("utf8");
  try {
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

export function appendTmpRecord(filename, record, cap = 300) {
  const filePath = `/tmp/${filename}`;
  const list = readTmpJson(filePath, []);
  const arr = Array.isArray(list) ? list : [];
  arr.push(record);
  const trimmed = arr.length > cap ? arr.slice(-cap) : arr;
  writeTmpJson(filePath, trimmed);
}
