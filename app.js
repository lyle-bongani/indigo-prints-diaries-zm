(() => {
  let payload = window.INITIAL_DATA || { products: [] };
  let ALL_PRODUCTS = payload.products || [];
  let currentVersion = payload.data_version || "";

  const marketKey = (payload.site_market || "ZW").toLowerCase();
  const STORAGE_SAVED_KEY = `indigo_2027_saved_${marketKey}`;
  const STORAGE_BAG_KEY = `indigo_2027_bag_${marketKey}`;

  const state = {
    filter: "all",
    sort: "featured",
    search: "",
    showAll: false,
    savedCodes: new Set(loadJsonStorage(STORAGE_SAVED_KEY, [])),
    quoteBag: loadJsonStorage(STORAGE_BAG_KEY, []),
    activeModalCode: null,
  };

  // DOM References
  const productGrid = document.getElementById("productGrid");
  const gridEmptyState = document.getElementById("gridEmptyState");
  const seeAllWrap = document.getElementById("seeAllWrap");
  const seeAllBtn = document.getElementById("seeAllBtn");
  const filterPills = document.querySelectorAll(".filter-pill");
  const sortSelect = document.getElementById("sortSelect");
  const activeFilterBanner = document.getElementById("activeFilterBanner");
  const activeFilterText = document.getElementById("activeFilterText");
  const clearActiveFilterBtn = document.getElementById("clearActiveFilterBtn");
  const emptyResetBtn = document.getElementById("emptyResetBtn");

  const totalStockMetric = document.getElementById("totalStockMetric");

  const searchToggleBtn = document.getElementById("searchToggleBtn");
  const searchOverlay = document.getElementById("searchOverlay");
  const searchInput = document.getElementById("searchInput");
  const searchClearBtn = document.getElementById("searchClearBtn");

  const mobileMenuBtn = document.getElementById("mobileMenuBtn");
  const mobileMenu = document.getElementById("mobileMenu");

  const savedToggleBtn = document.getElementById("savedToggleBtn");
  const savedCountEl = document.getElementById("savedCount");
  const quoteBagToggleBtn = document.getElementById("quoteBagToggleBtn");
  const quoteBagCountEl = document.getElementById("quoteBagCount");

  const brandingQuoteBtn = document.getElementById("brandingQuoteBtn");
  const footerOpenBagLink = document.getElementById("footerOpenBagLink");

  const tradeForm = document.getElementById("tradeForm");
  const tradeEmail = document.getElementById("tradeEmail");
  const tradeFeedback = document.getElementById("tradeFeedback");

  // Modal Elements
  const modalBackdrop = document.getElementById("productModalBackdrop");
  const modalCloseBtn = document.getElementById("modalCloseBtn");
  const modalMainImg = document.getElementById("modalMainImg");
  const modalThumbs = document.getElementById("modalThumbs");
  const modalSku = document.getElementById("modalSku");
  const modalStockBadge = document.getElementById("modalStockBadge");
  const modalTitle = document.getElementById("modalTitle");
  const modalPrice = document.getElementById("modalPrice");
  const modalSubtotalLine = document.getElementById("modalSubtotalLine");
  const modalDescription = document.getElementById("modalDescription");
  const modalSpecsGrid = document.getElementById("modalSpecsGrid");
  const modalMethods = document.getElementById("modalMethods");
  const modalQtyInput = document.getElementById("modalQtyInput");
  const modalAddToBagBtn = document.getElementById("modalAddToBagBtn");
  const modalPdfLink = document.getElementById("modalPdfLink");

  // Drawer Elements
  const quoteDrawerBackdrop = document.getElementById("quoteDrawerBackdrop");
  const quoteDrawer = document.getElementById("quoteDrawer");
  const drawerCloseBtn = document.getElementById("drawerCloseBtn");
  const drawerSubtitle = document.getElementById("drawerSubtitle");
  const drawerItems = document.getElementById("drawerItems");
  const drawerTotalUnits = document.getElementById("drawerTotalUnits");
  const drawerTotalCartons = document.getElementById("drawerTotalCartons");
  const drawerTotalAmount = document.getElementById("drawerTotalAmount");
  const openOrderFormBtn = document.getElementById("openOrderFormBtn");
  const whatsappQuoteBtn = document.getElementById("whatsappQuoteBtn");
  const copyQuoteBtn = document.getElementById("copyQuoteBtn");
  const exportQuoteCsvBtn = document.getElementById("exportQuoteCsvBtn");
  const drawerFeedback = document.getElementById("drawerFeedback");

  // Order Modal Elements
  const orderModalBackdrop = document.getElementById("orderModalBackdrop");
  const orderModalCloseBtn = document.getElementById("orderModalCloseBtn");
  const orderFormPanel = document.getElementById("orderFormPanel");
  const orderModalSummary = document.getElementById("orderModalSummary");
  const orderForm = document.getElementById("orderForm");
  const orderName = document.getElementById("orderName");
  const orderCompany = document.getElementById("orderCompany");
  const orderEmail = document.getElementById("orderEmail");
  const orderPhone = document.getElementById("orderPhone");
  const orderBranding = document.getElementById("orderBranding");
  const orderAddress = document.getElementById("orderAddress");
  const orderNotes = document.getElementById("orderNotes");
  const orderWebsite = document.getElementById("orderWebsite");
  const orderFormError = document.getElementById("orderFormError");
  const orderSubmitBtn = document.getElementById("orderSubmitBtn");
  const orderSuccessPanel = document.getElementById("orderSuccessPanel");
  const orderSuccessRef = document.getElementById("orderSuccessRef");
  const orderSuccessEmailNote = document.getElementById("orderSuccessEmailNote");
  const orderSuccessWhatsapp = document.getElementById("orderSuccessWhatsapp");
  const orderSuccessDoneBtn = document.getElementById("orderSuccessDoneBtn");

  const toastEl = document.getElementById("toast");
  let toastTimer = null;

  function loadJsonStorage(key, fallback) {
    try {
      const raw = localStorage.getItem(key);
      return raw ? JSON.parse(raw) : fallback;
    } catch {
      return fallback;
    }
  }

  function saveJsonStorage(key, value) {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch {
      // Ignore storage quota errors
    }
  }

  function showToast(message) {
    toastEl.textContent = message;
    toastEl.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toastEl.hidden = true;
    }, 2800);
  }

  function formatNumber(num) {
    return Number(num || 0).toLocaleString("en-US");
  }

  function formatCurrency(amount) {
    if (amount === null || amount === undefined || Number.isNaN(Number(amount))) {
      return "Request Quote";
    }
    const sym = payload.currency_symbol || "$";
    const space = Boolean(payload.currency_space) ? " " : "";
    return `${sym}${space}${Number(amount).toLocaleString("en-US", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })}`;
  }

  function escapeHtml(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function updateStockSummary() {
    if (totalStockMetric) {
      const totalStock = ALL_PRODUCTS.reduce((acc, p) => acc + (Number(p.available_stock) || 0), 0);
      totalStockMetric.textContent = formatNumber(totalStock);
    }
  }

  function getFilteredProducts() {
    const query = state.search.trim().toLowerCase();

    let list = ALL_PRODUCTS.filter((p) => {
      if (state.filter === "A5" || state.filter === "A4" || state.filter === "Set") {
        if (p.format !== state.filter) return false;
      } else if (state.filter === "in_stock") {
        if (!p.in_stock) return false;
      } else if (state.filter === "Satin" || state.filter === "Executive") {
        if (p.series !== state.filter) return false;
      } else if (state.filter === "StreamGraphite") {
        if (p.series !== "Stream" && p.series !== "Graphite") return false;
      } else if (state.filter === "saved") {
        if (!state.savedCodes.has(p.product_code)) return false;
      }

      if (query) {
        const haystack = [
          p.product_code,
          p.product_name,
          p.colours,
          p.material,
          p.description,
          p.branding_methods,
        ]
          .join(" ")
          .toLowerCase();
        if (!haystack.includes(query)) return false;
      }

      return true;
    });

    if (state.sort === "price-asc") {
      list = [...list].sort((a, b) => (a.retail_price ?? Number.MAX_SAFE_INTEGER) - (b.retail_price ?? Number.MAX_SAFE_INTEGER));
    } else if (state.sort === "price-desc") {
      list = [...list].sort((a, b) => (b.retail_price ?? -1) - (a.retail_price ?? -1));
    } else if (state.sort === "stock-desc") {
      list = [...list].sort((a, b) => (b.available_stock || 0) - (a.available_stock || 0));
    } else if (state.sort === "code-asc") {
      list = [...list].sort((a, b) => a.product_code.localeCompare(b.product_code));
    }

    return list;
  }

  function updateCountsAndPills() {
    savedCountEl.textContent = String(state.savedCodes.size);
    savedToggleBtn.setAttribute("aria-pressed", state.filter === "saved" ? "true" : "false");
    quoteBagCountEl.textContent = String(state.quoteBag.length);

    filterPills.forEach((pill) => {
      const f = pill.dataset.filter;
      pill.classList.toggle("is-active", f === state.filter);
    });

    const specialLabels = {
      Satin: "Collection: Satin Series",
      Executive: "Collection: Executive Line",
      StreamGraphite: "Collection: Stream & Graphite",
      saved: "Viewing Saved Diaries",
    };

    const parts = [];
    if (specialLabels[state.filter]) parts.push(specialLabels[state.filter]);
    if (state.search.trim()) parts.push(`Search: "${state.search.trim()}"`);

    if (parts.length > 0) {
      activeFilterText.textContent = parts.join(" | ");
      activeFilterBanner.hidden = false;
    } else {
      activeFilterBanner.hidden = true;
    }
  }

  function renderGrid() {
    const filtered = getFilteredProducts();
    const isDefaultUnfiltered = state.filter === "all" && !state.search.trim() && state.sort === "featured";
    const visible = isDefaultUnfiltered && !state.showAll ? filtered.slice(0, 8) : filtered;

    productGrid.innerHTML = "";

    if (visible.length === 0) {
      gridEmptyState.hidden = false;
      seeAllWrap.hidden = true;
      return;
    }

    gridEmptyState.hidden = true;

    const fragment = document.createDocumentFragment();
    visible.forEach((prod) => {
      const isSaved = state.savedCodes.has(prod.product_code);
      const card = document.createElement("article");
      card.className = "product-card";

      let badgeHtml = "";
      if (!prod.in_stock) {
        badgeHtml = `<span class="card-badge is-out">OUT OF STOCK</span>`;
      } else if (prod.format === "Set") {
        badgeHtml = `<span class="card-badge">GIFT SET</span>`;
      }

      const hasPrice = prod.retail_price !== null && prod.retail_price !== undefined;
      const priceStr = prod.retail_price_formatted || formatCurrency(prod.retail_price);

      const stockText = prod.in_stock
        ? `${formatNumber(prod.available_stock)} in stock`
        : "Out of stock";

      card.innerHTML = `
        <div class="product-media-box" data-open-code="${escapeHtml(prod.product_code)}">
          ${badgeHtml}
          <button type="button" class="card-wishlist-btn ${isSaved ? "is-saved" : ""}" data-wishlist-code="${escapeHtml(prod.product_code)}" aria-label="${isSaved ? "Remove from saved" : "Save diary"}" aria-pressed="${isSaved ? "true" : "false"}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="${isSaved ? "currentColor" : "none"}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
          </button>
          <img src="${escapeHtml(prod.primary_image_url)}" alt="${escapeHtml(prod.product_name)} (${escapeHtml(prod.colours)})" class="product-card-img" loading="lazy" />
        </div>
        <div class="card-meta">
          <div class="card-meta-left">
            <button type="button" class="card-title-btn" data-open-code="${escapeHtml(prod.product_code)}">${escapeHtml(prod.product_name)}</button>
            <p class="card-sub">${escapeHtml(prod.product_code)}, ${escapeHtml(prod.colours)}</p>
            <p class="card-price-line">
              <span class="card-price ${hasPrice ? "" : "is-pending"}">${escapeHtml(priceStr)}</span>
            </p>
            <p class="card-stock ${prod.in_stock ? "" : "is-out"}">${stockText}</p>
          </div>
          <button type="button" class="card-bag-btn" data-bag-code="${escapeHtml(prod.product_code)}" aria-label="Add ${escapeHtml(prod.product_name)} to Quote Bag">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
          </button>
        </div>
      `;

      fragment.appendChild(card);
    });

    productGrid.appendChild(fragment);

    if (isDefaultUnfiltered && filtered.length > 8) {
      seeAllWrap.hidden = false;
      seeAllBtn.textContent = state.showAll ? "Show Fewer" : `See All (${filtered.length})`;
    } else {
      seeAllWrap.hidden = true;
    }
  }

  function applyFilter(filterKey, shouldScroll = false) {
    state.filter = filterKey;
    state.showAll = filterKey !== "all";
    updateCountsAndPills();
    renderGrid();
    if (shouldScroll) {
      document.getElementById("collection").scrollIntoView({ behavior: "smooth" });
    }
  }

  function toggleSaved(code) {
    if (state.savedCodes.has(code)) {
      state.savedCodes.delete(code);
      showToast("Removed from Saved");
    } else {
      state.savedCodes.add(code);
      showToast("Saved to your shortlist");
    }
    saveJsonStorage(STORAGE_SAVED_KEY, [...state.savedCodes]);
    updateCountsAndPills();
    renderGrid();
  }

  function addToQuoteBag(code, qty = 50) {
    const cleanQty = Math.max(1, parseInt(qty, 10) || 1);
    const existing = state.quoteBag.find((item) => item.code === code);
    if (existing) {
      existing.qty += cleanQty;
    } else {
      state.quoteBag.push({ code, qty: cleanQty });
    }
    saveJsonStorage(STORAGE_BAG_KEY, state.quoteBag);
    updateCountsAndPills();
    renderDrawer();
    const prod = ALL_PRODUCTS.find((p) => p.product_code === code);
    showToast(`Added ${prod ? prod.product_name : code} to Quote Bag`);
  }

  function updateModalSubtotal(prod) {
    if (!prod || prod.retail_price === null || prod.retail_price === undefined) {
      modalSubtotalLine.textContent = "Submit a quote request for confirmed volume pricing and branding lead time.";
      return;
    }
    const qty = Math.max(1, parseInt(modalQtyInput.value, 10) || 1);
    modalSubtotalLine.textContent = `Estimated subtotal for ${formatNumber(qty)} units: ${formatCurrency(prod.retail_price * qty)}`;
  }

  function openModal(code) {
    const prod = ALL_PRODUCTS.find((p) => p.product_code === code);
    if (!prod) return;

    state.activeModalCode = code;
    modalSku.textContent = prod.product_code;
    modalTitle.textContent = `${prod.product_name} (${prod.colours})`;
    modalPrice.textContent = prod.retail_price_formatted || formatCurrency(prod.retail_price);

    modalDescription.textContent = prod.description;

    modalStockBadge.textContent = prod.in_stock
      ? `${formatNumber(prod.available_stock)} in stock`
      : "Out of stock";
    modalStockBadge.className = `modal-stock-pill${prod.in_stock ? "" : " is-out"}`;

    const images = prod.gallery_images && prod.gallery_images.length > 0
      ? prod.gallery_images
      : [prod.primary_image_url];
    const thumbs = prod.gallery_thumbnails && prod.gallery_thumbnails.length === images.length
      ? prod.gallery_thumbnails
      : images;

    modalMainImg.src = images[0];
    modalMainImg.alt = `${prod.product_name} ${prod.colours}`;

    modalThumbs.innerHTML = "";
    if (images.length > 1) {
      images.forEach((fullUrl, idx) => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = `modal-thumb-btn${idx === 0 ? " is-active" : ""}`;
        btn.setAttribute("aria-label", `View image ${idx + 1}`);
        btn.innerHTML = `<img src="${escapeHtml(thumbs[idx])}" alt="" loading="lazy" />`;
        btn.addEventListener("click", () => {
          modalMainImg.src = fullUrl;
          modalThumbs.querySelectorAll(".modal-thumb-btn").forEach((b) => b.classList.remove("is-active"));
          btn.classList.add("is-active");
        });
        modalThumbs.appendChild(btn);
      });
    }

    const specs = [
      ["Colour", prod.colours],
      ["Material", prod.material],
      ["Size", prod.size],
      ["Packaging", prod.packaging],
      ["Carton Weight", prod.carton_weight],
      ["Carton Size", prod.carton_dimensions],
      ["Qty / Carton", String(prod.quantity_per_carton)],
      ["Stock Arriving", prod.stock_arriving || "N/A"],
    ];
    modalSpecsGrid.innerHTML = specs
      .map(
        ([label, val]) => `
          <div class="spec-item">
            <dt>${escapeHtml(label)}</dt>
            <dd>${escapeHtml(val)}</dd>
          </div>
        `
      )
      .join("");

    const methods = prod.branding_methods_list || [];
    modalMethods.innerHTML = methods
      .map((m) => {
        const isDef = m.includes("(Default Method)");
        return `<span class="method-tag ${isDef ? "is-default" : ""}">${escapeHtml(m)}</span>`;
      })
      .join("");

    modalQtyInput.value = String(prod.quantity_per_carton || 50);
    updateModalSubtotal(prod);

    if (prod.branding_pdf_url) {
      modalPdfLink.href = prod.branding_pdf_url;
      modalPdfLink.hidden = false;
    } else {
      modalPdfLink.hidden = true;
    }

    modalBackdrop.hidden = false;
    document.body.style.overflow = "hidden";
  }

  function closeModal() {
    modalBackdrop.hidden = true;
    state.activeModalCode = null;
    if (quoteDrawer.hidden) {
      document.body.style.overflow = "";
    }
  }

  function renderDrawer() {
    drawerSubtitle.textContent = `${state.quoteBag.length} ${state.quoteBag.length === 1 ? "line" : "lines"} selected`;
    drawerFeedback.textContent = "";

    if (state.quoteBag.length === 0) {
      drawerItems.innerHTML = `<p class="drawer-empty">Your Quote Bag is empty. Click the bag icon on any diary card to build your corporate order.</p>`;
      drawerTotalUnits.textContent = "0";
      drawerTotalCartons.textContent = "0";
      drawerTotalAmount.textContent = "-";
      return;
    }

    let totalUnits = 0;
    let totalCartons = 0;
    let totalAmount = 0;
    let allPriced = true;

    drawerItems.innerHTML = state.quoteBag
      .map((entry) => {
        const prod = ALL_PRODUCTS.find((p) => p.product_code === entry.code);
        if (!prod) return "";
        const perCarton = Number(prod.quantity_per_carton) || 1;
        const cartons = Math.ceil(entry.qty / perCarton);
        totalUnits += entry.qty;
        totalCartons += cartons;

        const hasPrice = prod.retail_price !== null && prod.retail_price !== undefined;
        let priceMeta = "Request Quote";
        if (hasPrice) {
          const lineTotal = prod.retail_price * entry.qty;
          totalAmount += lineTotal;
          priceMeta = `${formatCurrency(prod.retail_price)} each | Subtotal: ${formatCurrency(lineTotal)}`;
        } else {
          allPriced = false;
        }

        return `
          <div class="drawer-item" data-drawer-code="${escapeHtml(prod.product_code)}">
            <div class="drawer-item-thumb">
              <img src="${escapeHtml(prod.primary_image_url)}" alt="${escapeHtml(prod.product_name)}" />
            </div>
            <div>
              <p class="drawer-item-title">${escapeHtml(prod.product_name)}</p>
              <p class="drawer-item-meta">${escapeHtml(prod.product_code)}, ${escapeHtml(prod.colours)} (${cartons} carton${cartons === 1 ? "" : "s"})</p>
              <p class="drawer-item-meta"><strong>${escapeHtml(priceMeta)}</strong></p>
              <div class="drawer-item-controls">
                <div class="qty-stepper">
                  <button type="button" data-step="-10" data-code="${escapeHtml(prod.product_code)}" aria-label="Decrease quantity">-</button>
                  <span>${formatNumber(entry.qty)}</span>
                  <button type="button" data-step="10" data-code="${escapeHtml(prod.product_code)}" aria-label="Increase quantity">+</button>
                </div>
                <button type="button" class="drawer-remove-btn" data-remove-code="${escapeHtml(prod.product_code)}">Remove</button>
              </div>
            </div>
          </div>
        `;
      })
      .join("");

    drawerTotalUnits.textContent = formatNumber(totalUnits);
    drawerTotalCartons.textContent = formatNumber(totalCartons);
    drawerTotalAmount.textContent = totalAmount > 0
      ? (allPriced ? formatCurrency(totalAmount) : `${formatCurrency(totalAmount)} + unpriced`)
      : "Request Quote";
  }

  function openDrawer() {
    renderDrawer();
    quoteDrawerBackdrop.hidden = false;
    quoteDrawer.hidden = false;
    document.body.style.overflow = "hidden";
  }

  function closeDrawer() {
    quoteDrawerBackdrop.hidden = true;
    quoteDrawer.hidden = true;
    if (modalBackdrop.hidden && orderModalBackdrop.hidden) {
      document.body.style.overflow = "";
    }
  }

  function openOrderModal() {
    if (state.quoteBag.length === 0) {
      drawerFeedback.textContent = "Add at least one diary before placing an order.";
      return;
    }
    let units = 0;
    let cartons = 0;
    let amount = 0;
    let allPriced = true;
    state.quoteBag.forEach((entry) => {
      const prod = ALL_PRODUCTS.find((p) => p.product_code === entry.code);
      if (!prod) return;
      units += entry.qty;
      cartons += Math.ceil(entry.qty / (Number(prod.quantity_per_carton) || 1));
      if (prod.retail_price !== null && prod.retail_price !== undefined) {
        amount += prod.retail_price * entry.qty;
      } else {
        allPriced = false;
      }
    });
    const totalLabel = amount > 0
      ? (allPriced ? formatCurrency(amount) : `${formatCurrency(amount)} + unpriced`)
      : "Quote on confirmation";

    orderModalSummary.textContent = `${state.quoteBag.length} line(s) | ${formatNumber(units)} units | ${formatNumber(cartons)} cartons | Est. Total: ${totalLabel}`;
    orderFormPanel.hidden = false;
    orderSuccessPanel.hidden = true;
    orderFormError.hidden = true;
    closeDrawer();
    orderModalBackdrop.hidden = false;
    document.body.style.overflow = "hidden";
    setTimeout(() => orderName.focus(), 50);
  }

  function closeOrderModal() {
    orderModalBackdrop.hidden = true;
    if (modalBackdrop.hidden && quoteDrawer.hidden) {
      document.body.style.overflow = "";
    }
  }

  function buildQuoteSummaryText() {
    if (state.quoteBag.length === 0) return "";
    const cur = payload.currency_code || "USD";
    const brand = payload.brand_name || "Indigo Prints";
    const lines = [`${brand} — 2027 Corporate Diaries Quote Request (${cur}):`];
    let totalUnits = 0;
    let totalAmount = 0;
    state.quoteBag.forEach((entry, idx) => {
      const prod = ALL_PRODUCTS.find((p) => p.product_code === entry.code);
      if (!prod) return;
      totalUnits += entry.qty;
      const unitStr = prod.retail_price !== null && prod.retail_price !== undefined
        ? `${formatCurrency(prod.retail_price)} | Line Total: ${formatCurrency(prod.retail_price * entry.qty)}`
        : "Request Quote";
      if (prod.retail_price !== null && prod.retail_price !== undefined) {
        totalAmount += prod.retail_price * entry.qty;
      }
      lines.push(`${idx + 1}. ${prod.product_code} | ${prod.product_name} (${prod.colours}) | Qty: ${entry.qty} | Unit: ${unitStr}`);
    });
    lines.push(`Total Units: ${totalUnits}`);
    if (totalAmount > 0) {
      lines.push(`Estimated Order Total (${cur}): ${formatCurrency(totalAmount)}`);
    }
    return lines.join("\n");
  }

  function exportQuoteCsv() {
    if (state.quoteBag.length === 0) {
      drawerFeedback.textContent = "Add at least one diary before exporting.";
      return;
    }
    const cur = payload.currency_code || "USD";
    const rows = [[
      "product_code",
      "product_name",
      "colours",
      "quantity",
      `unit_price_${cur.toLowerCase()}`,
      `line_total_${cur.toLowerCase()}`,
      "qty_per_carton",
      "available_stock",
      "branding_pdf_url",
    ]];
    state.quoteBag.forEach((entry) => {
      const prod = ALL_PRODUCTS.find((p) => p.product_code === entry.code);
      if (!prod) return;
      const unit = prod.retail_price !== null && prod.retail_price !== undefined ? prod.retail_price.toFixed(2) : "";
      const lineTotal = prod.retail_price !== null && prod.retail_price !== undefined ? (prod.retail_price * entry.qty).toFixed(2) : "";
      rows.push([
        prod.product_code,
        prod.product_name,
        prod.colours,
        String(entry.qty),
        unit,
        lineTotal,
        String(prod.quantity_per_carton),
        String(prod.available_stock),
        prod.branding_pdf_url || "",
      ]);
    });
    const csvContent = rows
      .map((r) => r.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(","))
      .join("\r\n");

    const blob = new Blob(["\ufeff" + csvContent], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `indigo-prints-2027-quote-${cur.toLowerCase()}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
    drawerFeedback.textContent = `Downloaded indigo-prints-2027-quote-${cur.toLowerCase()}.csv`;
  }

  function applyUpdatedPayload(nextPayload) {
    if (!nextPayload || !Array.isArray(nextPayload.products)) return;
    payload = nextPayload;
    ALL_PRODUCTS = nextPayload.products;
    currentVersion = nextPayload.data_version || "";

    updateStockSummary();
    updateCountsAndPills();
    renderGrid();
    renderDrawer();
    if (state.activeModalCode) {
      openModal(state.activeModalCode);
    }
  }

  async function pollLatestProducts() {
    try {
      const res = await fetch("api/products.php", { cache: "no-store" });
      if (!res.ok) return;
      const nextPayload = await res.json();
      if (nextPayload && nextPayload.data_version && nextPayload.data_version !== currentVersion) {
        applyUpdatedPayload(nextPayload);
      }
    } catch {
      // Silent background poll retry on next interval
    }
  }

  // Event Listeners
  modalQtyInput.addEventListener("input", () => {
    if (!state.activeModalCode) return;
    const prod = ALL_PRODUCTS.find((p) => p.product_code === state.activeModalCode);
    updateModalSubtotal(prod);
  });

  filterPills.forEach((pill) => {
    pill.addEventListener("click", () => {
      applyFilter(pill.dataset.filter, false);
    });
  });

  sortSelect.addEventListener("change", () => {
    state.sort = sortSelect.value;
    renderGrid();
  });

  seeAllBtn.addEventListener("click", () => {
    state.showAll = !state.showAll;
    renderGrid();
  });

  clearActiveFilterBtn.addEventListener("click", () => {
    state.search = "";
    searchInput.value = "";
    applyFilter("all", false);
  });

  emptyResetBtn.addEventListener("click", () => {
    state.search = "";
    searchInput.value = "";
    applyFilter("all", false);
  });

  productGrid.addEventListener("click", (e) => {
    const wishBtn = e.target.closest("[data-wishlist-code]");
    if (wishBtn) {
      e.stopPropagation();
      toggleSaved(wishBtn.dataset.wishlistCode);
      return;
    }

    const bagBtn = e.target.closest("[data-bag-code]");
    if (bagBtn) {
      e.stopPropagation();
      addToQuoteBag(bagBtn.dataset.bagCode, 50);
      return;
    }

    const openTarget = e.target.closest("[data-open-code]");
    if (openTarget) {
      openModal(openTarget.dataset.openCode);
    }
  });

  document.querySelectorAll("[data-bento-filter]").forEach((tile) => {
    const handler = () => applyFilter(tile.dataset.bentoFilter, true);
    tile.addEventListener("click", handler);
    tile.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        handler();
      }
    });
  });

  document.querySelectorAll("[data-nav-filter], [data-footer-filter]").forEach((link) => {
    link.addEventListener("click", () => {
      const f = link.dataset.navFilter || link.dataset.footerFilter;
      if (f) applyFilter(f, false);
      mobileMenu.hidden = true;
      mobileMenuBtn.setAttribute("aria-expanded", "false");
    });
  });

  searchToggleBtn.addEventListener("click", () => {
    const isHidden = searchOverlay.hidden;
    searchOverlay.hidden = !isHidden;
    searchToggleBtn.setAttribute("aria-expanded", String(isHidden));
    if (isHidden) {
      searchInput.focus();
    }
  });

  searchInput.addEventListener("input", () => {
    state.search = searchInput.value;
    updateCountsAndPills();
    renderGrid();
  });

  searchClearBtn.addEventListener("click", () => {
    state.search = "";
    searchInput.value = "";
    searchOverlay.hidden = true;
    searchToggleBtn.setAttribute("aria-expanded", "false");
    updateCountsAndPills();
    renderGrid();
  });

  mobileMenuBtn.addEventListener("click", () => {
    const nextHidden = !mobileMenu.hidden;
    mobileMenu.hidden = nextHidden;
    mobileMenuBtn.setAttribute("aria-expanded", String(!nextHidden));
  });

  savedToggleBtn.addEventListener("click", () => {
    const nextFilter = state.filter === "saved" ? "all" : "saved";
    applyFilter(nextFilter, true);
  });

  quoteBagToggleBtn.addEventListener("click", openDrawer);
  footerOpenBagLink.addEventListener("click", (e) => {
    e.preventDefault();
    openDrawer();
  });

  brandingQuoteBtn.addEventListener("click", () => {
    if (state.quoteBag.length > 0) {
      openDrawer();
    } else {
      document.getElementById("trade-desk").scrollIntoView({ behavior: "smooth" });
      setTimeout(() => tradeEmail.focus(), 400);
    }
  });

  modalCloseBtn.addEventListener("click", closeModal);
  modalBackdrop.addEventListener("click", (e) => {
    if (e.target === modalBackdrop) closeModal();
  });

  modalAddToBagBtn.addEventListener("click", () => {
    if (!state.activeModalCode) return;
    addToQuoteBag(state.activeModalCode, modalQtyInput.value);
    closeModal();
    openDrawer();
  });

  drawerCloseBtn.addEventListener("click", closeDrawer);
  quoteDrawerBackdrop.addEventListener("click", closeDrawer);

  drawerItems.addEventListener("click", (e) => {
    const stepBtn = e.target.closest("[data-step]");
    if (stepBtn) {
      const code = stepBtn.dataset.code;
      const delta = parseInt(stepBtn.dataset.step, 10);
      const item = state.quoteBag.find((x) => x.code === code);
      if (item) {
        item.qty = Math.max(1, item.qty + delta);
        saveJsonStorage(STORAGE_BAG_KEY, state.quoteBag);
        updateCountsAndPills();
        renderDrawer();
      }
      return;
    }

    const remBtn = e.target.closest("[data-remove-code]");
    if (remBtn) {
      const code = remBtn.dataset.removeCode;
      state.quoteBag = state.quoteBag.filter((x) => x.code !== code);
      saveJsonStorage(STORAGE_BAG_KEY, state.quoteBag);
      updateCountsAndPills();
      renderDrawer();
    }
  });

  if (openOrderFormBtn) {
    openOrderFormBtn.addEventListener("click", openOrderModal);
  }

  if (orderModalCloseBtn) {
    orderModalCloseBtn.addEventListener("click", closeOrderModal);
  }

  if (orderModalBackdrop) {
    orderModalBackdrop.addEventListener("click", (e) => {
      if (e.target === orderModalBackdrop) closeOrderModal();
    });
  }

  if (orderSuccessDoneBtn) {
    orderSuccessDoneBtn.addEventListener("click", closeOrderModal);
  }

  if (orderForm) {
    orderForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      orderFormError.hidden = true;

      const nameVal = orderName.value.trim();
      const emailVal = orderEmail.value.trim();
      const phoneVal = orderPhone.value.trim();

      if (!nameVal || !phoneVal || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
        orderFormError.textContent = "Please enter your full name, valid email address, and phone number.";
        orderFormError.hidden = false;
        return;
      }

      orderSubmitBtn.disabled = true;
      orderSubmitBtn.textContent = "Submitting Order...";

      try {
        const res = await fetch("api/order.php", {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify({
            customer_name: nameVal,
            company_name: orderCompany.value.trim(),
            customer_email: emailVal,
            customer_phone: phoneVal,
            branding_method: orderBranding.value,
            delivery_address: orderAddress.value.trim(),
            notes: orderNotes.value.trim(),
            website: orderWebsite.value,
            items: state.quoteBag.map((entry) => ({
              product_code: entry.code,
              quantity: entry.qty,
            })),
          }),
        });

        const data = await res.json();
        if (!res.ok || !data || !data.ok) {
          orderFormError.textContent = (data && data.error) ? data.error : "Order submission failed. Please try again.";
          orderFormError.hidden = false;
          return;
        }

        orderSuccessRef.textContent = data.order_ref;
        orderSuccessEmailNote.textContent = `Order ${data.order_ref} saved and emailed to ${data.order_email || "spemediaapps@gmail.com"} (Est. Total: ${data.estimated_total_formatted}). Click below to confirm directly on WhatsApp.`;
        if (data.whatsapp_url) {
          orderSuccessWhatsapp.href = data.whatsapp_url;
        }
        orderFormPanel.hidden = true;
        orderSuccessPanel.hidden = false;

        state.quoteBag = [];
        saveJsonStorage(STORAGE_BAG_KEY, state.quoteBag);
        updateCountsAndPills();
        renderDrawer();
        orderForm.reset();
        showToast(`Order ${data.order_ref} submitted.`);
      } catch {
        orderFormError.textContent = "Network error submitting order. Please try again or send via WhatsApp.";
        orderFormError.hidden = false;
      } finally {
        orderSubmitBtn.disabled = false;
        orderSubmitBtn.textContent = "Submit Order";
      }
    });
  }

  if (whatsappQuoteBtn) {
    whatsappQuoteBtn.addEventListener("click", () => {
      const text = buildQuoteSummaryText();
      if (!text) {
        drawerFeedback.textContent = "Add at least one diary before sending on WhatsApp.";
        return;
      }
      const phone = String(payload.order_whatsapp || payload.brand_whatsapp || "263776260360").replace(/\D/g, "");
      const waUrl = `https://wa.me/${phone}?text=${encodeURIComponent(text)}`;
      window.open(waUrl, "_blank", "noopener,noreferrer");
      drawerFeedback.textContent = "Opened WhatsApp quote draft.";
    });
  }

  copyQuoteBtn.addEventListener("click", async () => {
    const text = buildQuoteSummaryText();
    if (!text) {
      drawerFeedback.textContent = "Add at least one diary before copying.";
      return;
    }
    try {
      await navigator.clipboard.writeText(text);
      drawerFeedback.textContent = "Quote summary copied to clipboard.";
    } catch {
      drawerFeedback.textContent = "Clipboard blocked by browser; use Export Quote CSV.";
    }
  });

  exportQuoteCsvBtn.addEventListener("click", exportQuoteCsv);

  tradeForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    const emailVal = tradeEmail.value.trim();
    if (!emailVal || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
      tradeFeedback.textContent = "Please enter a valid work email address.";
      return;
    }

    const submitBtn = tradeForm.querySelector("button[type='submit']");
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = "Sending...";
    }
    tradeFeedback.textContent = "Submitting your request...";

    try {
      const res = await fetch("api/enquiry.php", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          email: emailVal,
          message: `Requesting ${payload.currency_code || "USD"} corporate diary volume schedule and branding lead times.`,
        }),
      });
      const data = await res.json();
      if (res.ok && data && data.ok) {
        tradeFeedback.textContent = `Request ${data.enquiry_ref} sent to ${data.order_email || "spemediaapps@gmail.com"}.`;
        tradeEmail.value = "";
      } else {
        tradeFeedback.textContent = (data && data.error) ? data.error : "Unable to submit request.";
      }
    } catch {
      tradeFeedback.textContent = "Network error sending request. Please email spemediaapps@gmail.com directly.";
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = "Submit";
      }
    }
  });

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      if (!orderModalBackdrop.hidden) closeOrderModal();
      if (!modalBackdrop.hidden) closeModal();
      if (!quoteDrawer.hidden) closeDrawer();
      if (!searchOverlay.hidden) {
        searchOverlay.hidden = true;
        searchToggleBtn.setAttribute("aria-expanded", "false");
      }
    }
  });

  // Scroll Reveal Observer
  const revealEls = document.querySelectorAll(".reveal");
  if ("IntersectionObserver" in window && !window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add("is-visible");
            observer.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.08 }
    );
    revealEls.forEach((el) => observer.observe(el));
  } else {
    revealEls.forEach((el) => el.classList.add("is-visible"));
  }

  // Indigo Prints WhatsApp Chat Widget
  function initWhatsAppWidget() {
    const number = String(payload.order_whatsapp || payload.brand_whatsapp || "263776260360").replace(/\D/g, "");
    if (!number) return;
    const brandName = payload.brand_name || "Indigo Prints";
    const greeting = `Hello, thanks for contacting ${brandName}. Ask about 2027 corporate diaries, diary sets or custom branding and our team will reply.`;
    const waMark = `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.65.08-.3-.15-1.26-.47-2.4-1.48-.89-.79-1.49-1.76-1.66-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.53.15-.18.2-.3.3-.5.1-.2.05-.38-.02-.53-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.01-1.04 2.48s1.06 2.87 1.21 3.07c.15.2 2.1 3.2 5.08 4.49.71.3 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.17-1.42-.07-.13-.27-.2-.57-.35ZM12.05 21.5h-.01a9.5 9.5 0 0 1-4.84-1.33l-.35-.2-3.6.94.96-3.5-.23-.36a9.44 9.44 0 0 1-1.45-5.05c0-5.22 4.27-9.47 9.53-9.47 2.54 0 4.93.99 6.73 2.78a9.42 9.42 0 0 1 2.79 6.7c0 5.22-4.28 9.49-9.53 9.49ZM19.5 4.4A11.2 11.2 0 0 0 12.05 1C5.85 1 .8 6.03.8 12.2c0 1.97.52 3.9 1.5 5.6L.7 23.5l5.85-1.53a11.3 11.3 0 0 0 5.5 1.4h.01c6.2 0 11.25-5.03 11.25-11.2a11.1 11.1 0 0 0-3.3-7.92Z"/></svg>`;

    const wrap = document.createElement("div");
    wrap.innerHTML = `
      <div class="wa-panel" id="wa-panel" role="dialog" aria-label="Chat on WhatsApp" hidden>
        <div class="wa-head">
          <span class="wa-avatar">${waMark}</span>
          <span class="wa-who">
            <strong id="wa-name"></strong>
            <small>Typically replies within business hours</small>
          </span>
          <button type="button" class="wa-close" id="wa-close" aria-label="Close chat">&times;</button>
        </div>
        <div class="wa-body"><p class="wa-bubble" id="wa-greeting"></p></div>
        <div class="wa-compose">
          <label class="sr-only" for="wa-message">Your message</label>
          <textarea id="wa-message" rows="1" placeholder="Type a message"></textarea>
          <button type="button" class="wa-send" id="wa-send" aria-label="Send on WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg>
          </button>
        </div>
      </div>
      <button type="button" class="wa-launcher" id="wa-launcher" aria-expanded="false" aria-controls="wa-panel" aria-label="Chat with us on WhatsApp">${waMark}</button>`;
    document.body.append(...wrap.children);

    document.getElementById("wa-name").textContent = brandName;
    document.getElementById("wa-greeting").textContent = greeting;

    const panel = document.getElementById("wa-panel");
    const launcher = document.getElementById("wa-launcher");
    const box = document.getElementById("wa-message");

    function openPanel(open) {
      panel.hidden = !open;
      launcher.setAttribute("aria-expanded", String(open));
      launcher.classList.toggle("open", open);
      launcher.setAttribute("aria-label", open ? "Close WhatsApp chat" : "Chat with us on WhatsApp");
      if (open) box.focus();
    }

    function send() {
      const text = box.value.trim();
      if (!text) return;
      window.open(`https://wa.me/${number}?text=${encodeURIComponent(text)}`, "_blank", "noopener,noreferrer");
      box.value = "";
      openPanel(false);
    }

    launcher.addEventListener("click", () => openPanel(panel.hidden));
    document.getElementById("wa-close").addEventListener("click", () => openPanel(false));
    document.getElementById("wa-send").addEventListener("click", send);
    box.addEventListener("keydown", (event) => {
      if (event.key === "Enter" && !event.shiftKey) {
        event.preventDefault();
        send();
      }
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && !panel.hidden) openPanel(false);
    });
  }

  // Initial Render & Silent Background Refresh
  updateStockSummary();
  updateCountsAndPills();
  renderGrid();
  renderDrawer();
  initWhatsAppWidget();

  setInterval(pollLatestProducts, 60000);
})();
