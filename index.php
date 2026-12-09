<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/tog_sync.php';

$payload = build_public_payload(__DIR__, false);
$siteMarket = (string) ($payload['site_market'] ?? 'ZW');
$siteName = (string) ($payload['site_name'] ?? 'Indigo Prints 2027 Diaries');
$brandName = (string) ($payload['brand_name'] ?? 'Indigo Prints Zimbabwe');
$brandShort = (string) ($payload['brand_short_name'] ?? 'Indigo Prints');
$brandMainUrl = (string) ($payload['brand_main_url'] ?? 'https://www.indigoprints.co.zw/');
$brandCatalogueUrl = (string) ($payload['brand_catalogue_url'] ?? 'https://catalogue.indigoprints.co.zw/');
$brandAnnouncement = (string) ($payload['brand_announcement'] ?? 'Countrywide delivery. In-house corporate branding.');
$regionLabel = (string) ($payload['site_region_label'] ?? 'USD / Zimbabwe');
$stockLabel = (string) ($payload['site_stock_label'] ?? 'Harare Branding Floor & Zimbabwe Dispatch');
$heroSubtitle = (string) ($payload['brand_hero_subtitle'] ?? 'Branded A5, A4, and boxed executive diary sets supplied and branded in house.');
$footerDesc = (string) ($payload['brand_footer_desc'] ?? 'Branded corporate diaries, workwear, and promotional gifts.');
$brandAddress = (string) ($payload['brand_address'] ?? '18203 Dan Judson Road, Milton Park, Harare');
$brandPhone = (string) ($payload['brand_phone'] ?? '+263 77 626 0360');
$brandTelHref = 'tel:' . preg_replace('/[^+\d]/', '', $brandPhone);
$brandWhatsapp = preg_replace('/\D/', '', (string) ($payload['brand_whatsapp'] ?? '263776260360'));
$brandEmail = (string) ($payload['brand_email'] ?? 'spemediaapps@gmail.com');
$orderEmail = (string) ($payload['order_email'] ?? $brandEmail);
$orderWhatsapp = preg_replace('/\D/', '', (string) ($payload['order_whatsapp'] ?? $brandWhatsapp));
$orderWhatsappDisplay = (string) ($payload['order_whatsapp_display'] ?? '+263 77 626 0360');
$brandHours = (string) ($payload['brand_hours'] ?? 'Mon to Fri, 08:00 - 17:00');
$brandCurrencyNote = (string) ($payload['brand_currency_note'] ?? 'Prices shown in US dollars.');
$brandCopyright = (string) ($payload['brand_copyright'] ?? '© 2026 Indigo Prints Zimbabwe');

$currencyCode = (string) ($payload['currency_code'] ?? 'USD');
$markupPercent = (float) ($payload['markup_percent'] ?? 100);
$totalStock = 0;
foreach ($payload['products'] ?? [] as $item) {
    $totalStock += (int) ($item['available_stock'] ?? 0);
}
$totalStockFormatted = number_format($totalStock);
$h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="icon" type="image/png" href="assets/favicon.png" />
  <link rel="apple-touch-icon" href="assets/favicon.png" />
  <title>2027 Corporate Diaries | <?= $h($brandName) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="styles.css" />
</head>
<body>
  <!-- Top Announcement & Live Sync Strip -->
  <div class="announcement-bar" role="region" aria-label="Delivery and live pricing status">
    <p class="announcement-text">
      <?= $h($brandAnnouncement) ?>
      <span id="syncStatusText" class="sync-status-inline"></span>
    </p>
    <div class="announcement-actions">
      <button type="button" class="announcement-sync-btn" id="syncNowBtn">Sync Now</button>
      <a href="#collection" class="announcement-cta">Explore</a>
    </div>
  </div>

  <!-- Full-Bleed Hero Banner with Overlaid Navigation -->
  <header class="hero" id="top">
    <div class="hero-media" aria-hidden="true">
      <img src="assets/hero-editorial.jpg" alt="" class="hero-bg-img" />
      <div class="hero-scrim"></div>
    </div>

    <nav class="top-nav" aria-label="Primary navigation">
      <div class="nav-inner">
        <div class="nav-left">
          <a href="#top" class="brand-home-link" aria-label="<?= $h($brandName) ?>">
            <span class="brand-logo-wrap">
              <img src="assets/logo.webp" alt="<?= $h($brandShort) ?>" class="brand-logo-img" />
            </span>
            <span class="brand-market-tag"><?= $h($siteMarket) ?> / <?= $h($currencyCode) ?></span>
          </a>
          <ul class="nav-links" id="navLinks">
            <li><a href="<?= $h($brandMainUrl) ?>" target="_blank" rel="noopener noreferrer">Main Site</a></li>
            <li><a href="<?= $h($brandCatalogueUrl) ?>" target="_blank" rel="noopener noreferrer">Full Catalogue</a></li>
            <li><a href="#collection" data-nav-filter="all">2027 Diaries</a></li>
            <li><a href="#branding">Branding</a></li>
            <li><a href="#collection" data-nav-filter="Set">Sets</a></li>
          </ul>
        </div>

        <div class="nav-actions">
          <button type="button" class="nav-action-btn" id="searchToggleBtn" aria-expanded="false" aria-controls="searchOverlay">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <span class="nav-action-label">Search</span>
          </button>

          <button type="button" class="nav-action-btn" id="quoteBagToggleBtn" aria-controls="quoteDrawer">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            <span class="nav-action-label">Quote Bag (<span id="quoteBagCount">0</span>)</span>
          </button>

          <button type="button" class="nav-action-btn" id="savedToggleBtn" aria-pressed="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
            <span class="nav-action-label">Saved (<span id="savedCount">0</span>)</span>
          </button>

          <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle menu" aria-expanded="false" aria-controls="mobileMenu">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/></svg>
          </button>
        </div>
      </div>

      <!-- Mobile Dropdown Menu -->
      <div class="mobile-menu" id="mobileMenu" hidden>
        <a href="<?= $h($brandMainUrl) ?>" target="_blank" rel="noopener noreferrer">Main Site</a>
        <a href="<?= $h($brandCatalogueUrl) ?>" target="_blank" rel="noopener noreferrer">Full Catalogue</a>
        <a href="#collection" data-nav-filter="all">2027 Diaries</a>
        <a href="#branding">Branding</a>
        <a href="#collection" data-nav-filter="Set">Sets</a>
      </div>

      <!-- Live Search Bar Overlay -->
      <div class="search-overlay" id="searchOverlay" hidden>
        <div class="search-overlay-inner">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="search" id="searchInput" class="search-input" placeholder="Search by diary name, SKU code, colour, or material..." aria-label="Search diaries" />
          <button type="button" class="search-clear-btn" id="searchClearBtn" aria-label="Clear search">Clear</button>
        </div>
      </div>
    </nav>

    <div class="hero-content">
      <h1 class="hero-title"><?= $h($siteName) ?></h1>
      <p class="hero-subtitle"><?= $h($heroSubtitle) ?></p>
      <a href="#collection" class="hero-cta">Shop Collection</a>
    </div>
  </header>

  <main>
    <!-- Section 2: 2027 Collection Grid -->
    <section class="section collection-section reveal" id="collection" aria-labelledby="collectionHeading">
      <div class="container">
        <div class="section-header-center">
          <h2 id="collectionHeading" class="section-title">2027 Collection</h2>
          <p class="section-subtitle">Page-a-day 2027 diaries priced in <?= $h($currencyCode) ?> with daily quotes, satin bookmarks, and in-house corporate branding.</p>
        </div>

        <div class="filter-toolbar">
          <div class="filter-pills" role="group" aria-label="Filter diaries by format or availability">
            <button type="button" class="filter-pill is-active" data-filter="all">All (18)</button>
            <button type="button" class="filter-pill" data-filter="A5">A5 Diaries (6)</button>
            <button type="button" class="filter-pill" data-filter="A4">A4 Diaries (6)</button>
            <button type="button" class="filter-pill" data-filter="Set">Diary Sets (6)</button>
            <button type="button" class="filter-pill" data-filter="in_stock">In Stock (14)</button>
          </div>

          <div class="sort-control">
            <label for="sortSelect" class="sr-only">Sort products</label>
            <select id="sortSelect" class="sort-select" aria-label="Sort products">
              <option value="featured">Sort: Featured</option>
              <option value="price-asc">Sort: Price Low to High</option>
              <option value="price-desc">Sort: Price High to Low</option>
              <option value="stock-desc">Sort: Stock High to Low</option>
              <option value="code-asc">Sort: Code A to Z</option>
            </select>
          </div>
        </div>

        <div class="active-filter-banner" id="activeFilterBanner" hidden>
          <span id="activeFilterText"></span>
          <button type="button" class="clear-active-filter" id="clearActiveFilterBtn">Reset</button>
        </div>

        <div class="product-grid" id="productGrid" aria-live="polite"></div>

        <div class="grid-empty-state" id="gridEmptyState" hidden>
          <p>No diaries match the active filter or search term.</p>
          <button type="button" class="btn-obsidian" id="emptyResetBtn">Show All Diaries</button>
        </div>

        <div class="see-all-wrap" id="seeAllWrap">
          <button type="button" class="btn-obsidian" id="seeAllBtn">See All (18)</button>
        </div>
      </div>
    </section>

    <!-- Section 3: Split Editorial Feature -->
    <section class="section branding-section reveal" id="branding" aria-labelledby="brandingHeading">
      <div class="container">
        <div class="editorial-split">
          <div class="editorial-media">
            <img src="assets/studio-showroom.jpg" alt="Indigo Prints corporate stationery showroom showcasing 2027 black, slate blue, and graphite executive diaries" class="editorial-img" loading="lazy" />
          </div>

          <div class="editorial-copy">
            <h2 id="brandingHeading" class="editorial-title">Precision Branding Across Every 2027 Diary</h2>
            <p class="editorial-body">Indigo Prints brands Satin PU, Executive, Graphite, and Stream covers in house using Silk Screening, Debossing, Foiling, Full Colour Print, and Pspec individual name personalization.</p>

            <div class="metric-block">
              <p class="metric-label"><?= $h($stockLabel) ?></p>
              <div class="metric-row">
                <span class="metric-value" id="totalStockMetric"><?= $h($totalStockFormatted) ?></span>
                <span class="metric-unit">units available</span>
              </div>
            </div>

            <button type="button" class="btn-obsidian" id="brandingQuoteBtn">Request a Quote</button>
          </div>
        </div>
      </div>
    </section>

    <!-- Section 4: Featured Collections Bento Grid -->
    <section class="section collections-section reveal" id="collections" aria-labelledby="collectionsHeading">
      <div class="container">
        <div class="section-header-center">
          <h2 id="collectionsHeading" class="section-title">Featured Collections</h2>
          <p class="section-subtitle">Explore by format, cover finish, or boxed executive set to build your 2027 order.</p>
        </div>

        <div class="bento-grid">
          <!-- Column 1: Short + Tall -->
          <div class="bento-col">
            <article class="bento-tile bento-short" data-bento-filter="A5" tabindex="0" role="button" aria-label="Filter by A5 Diaries">
              <img src="https://d26twfyyg2p8xh.cloudfront.net/ST301BA5_1st.jpg" alt="Satin Diary A5 Black" class="bento-img" loading="lazy" />
              <div class="bento-scrim"></div>
              <div class="bento-content">
                <h3 class="bento-title">A5 Diaries</h3>
              </div>
            </article>

            <article class="bento-tile bento-tall bento-featured" data-bento-filter="Executive" tabindex="0" role="button" aria-label="Discover Executive Line">
              <img src="https://d26twfyyg2p8xh.cloudfront.net/ST302BA5_1st.jpg" alt="Executive Diary A5 Black" class="bento-img" loading="lazy" />
              <div class="bento-scrim"></div>
              <div class="bento-content">
                <h3 class="bento-title">Executive Line</h3>
                <p class="bento-desc">Stitched Koskin covers in A5, A4, and boxed pen sets.</p>
                <span class="bento-pill">Discover</span>
              </div>
            </article>
          </div>

          <!-- Column 2: Tall + Short -->
          <div class="bento-col">
            <article class="bento-tile bento-tall" data-bento-filter="A4" tabindex="0" role="button" aria-label="Filter by A4 Diaries">
              <img src="https://d26twfyyg2p8xh.cloudfront.net/ST301BA4_1st.jpg" alt="Satin Diary A4 Black" class="bento-img" loading="lazy" />
              <div class="bento-scrim"></div>
              <div class="bento-content">
                <h3 class="bento-title">A4 Diaries</h3>
              </div>
            </article>

            <article class="bento-tile bento-short" data-bento-filter="Set" tabindex="0" role="button" aria-label="Filter by Diary Sets">
              <img src="https://d26twfyyg2p8xh.cloudfront.net/ST338SetE_1st.jpg" alt="Stream Diary Set Blue" class="bento-img" loading="lazy" />
              <div class="bento-scrim"></div>
              <div class="bento-content">
                <h3 class="bento-title">Diary Sets</h3>
              </div>
            </article>
          </div>

          <!-- Column 3: Short + Tall -->
          <div class="bento-col">
            <article class="bento-tile bento-short" data-bento-filter="Satin" tabindex="0" role="button" aria-label="Filter by Satin Series">
              <img src="https://d26twfyyg2p8xh.cloudfront.net/ST301EA5_1st.jpg" alt="Satin Diary A5 Blue" class="bento-img" loading="lazy" />
              <div class="bento-scrim"></div>
              <div class="bento-content">
                <h3 class="bento-title">Satin Series</h3>
              </div>
            </article>

            <article class="bento-tile bento-tall" data-bento-filter="StreamGraphite" tabindex="0" role="button" aria-label="Filter by Stream and Graphite">
              <img src="https://d26twfyyg2p8xh.cloudfront.net/ST404BA5_1st.jpg" alt="Graphite Diary A5 Black-Grey" class="bento-img" loading="lazy" />
              <div class="bento-scrim"></div>
              <div class="bento-content">
                <h3 class="bento-title">Stream &amp; Graphite</h3>
              </div>
            </article>
          </div>
        </div>
      </div>
    </section>

    <!-- Section 5: Atmospheric Trade Catalogue Strip -->
    <section class="trade-banner reveal" id="trade-desk" aria-labelledby="tradeHeading">
      <div class="trade-banner-media" aria-hidden="true">
        <img src="assets/newsletter-banner.jpg" alt="" class="trade-banner-img" loading="lazy" />
        <div class="trade-banner-scrim"></div>
      </div>

      <div class="trade-banner-content">
        <h2 id="tradeHeading" class="trade-title">Request Corporate Quote &amp; Branding Rates (<?= $h($currencyCode) ?>)</h2>
        <p class="trade-subtitle">Enter your work email for <?= $h($brandName) ?> volume schedules, branding lead times, and dispatch dates.</p>
        <form class="trade-form" id="tradeForm" novalidate>
          <label for="tradeEmail" class="sr-only">Work email address</label>
          <input type="email" id="tradeEmail" class="trade-input" placeholder="Your Email" required />
          <button type="submit" class="trade-submit-btn">Submit</button>
        </form>
        <p class="trade-feedback" id="tradeFeedback" role="status" aria-live="polite"></p>
        <div class="trade-contact-line">
          <a href="https://wa.me/<?= $h($orderWhatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp <?= $h($orderWhatsappDisplay) ?></a>
          <a href="<?= $h($brandTelHref) ?>">Call <?= $h($brandPhone) ?></a>
          <a href="mailto:<?= $h($orderEmail) ?>"><?= $h($orderEmail) ?></a>
          <span><?= $h($brandHours) ?></span>
        </div>
      </div>
    </section>
  </main>

  <!-- Section 6: Indigo Prints Footer -->
  <footer class="site-footer">
    <div class="container">
      <div class="footer-top">
        <div class="footer-brand">
          <a href="#top" class="brand-logo-wrap footer-logo-wrap" aria-label="<?= $h($brandName) ?>">
            <img src="assets/logo.webp" alt="<?= $h($brandShort) ?>" class="brand-logo-img" />
          </a>
          <p class="footer-desc"><?= $h($footerDesc) ?></p>
          <p class="footer-contact">
            <?= $h($brandAddress) ?><br />
            <a href="<?= $h($brandTelHref) ?>"><?= $h($brandPhone) ?></a><br />
            <a href="https://wa.me/<?= $h($orderWhatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp <?= $h($orderWhatsappDisplay) ?></a><br />
            <a href="mailto:<?= $h($orderEmail) ?>"><?= $h($orderEmail) ?></a><br />
            <?= $h($brandHours) ?>
          </p>
          <p class="footer-currency-note"><?= $h($brandCurrencyNote) ?></p>
        </div>

        <div class="footer-columns">
          <div class="footer-col">
            <h3>2027 Diaries</h3>
            <ul>
              <li><a href="#collection" data-footer-filter="A5">A5 Diaries</a></li>
              <li><a href="#collection" data-footer-filter="A4">A4 Diaries</a></li>
              <li><a href="#collection" data-footer-filter="Set">Diary Sets</a></li>
              <li><a href="#collection" data-footer-filter="Satin">Satin Series</a></li>
              <li><a href="#collection" data-footer-filter="Executive">Executive Line</a></li>
              <li><a href="#collection" data-footer-filter="StreamGraphite">Stream &amp; Graphite</a></li>
            </ul>
          </div>

          <div class="footer-col">
            <h3><?= $h($brandShort) ?></h3>
            <ul>
              <li><a href="<?= $h($brandMainUrl) ?>" target="_blank" rel="noopener noreferrer">Main Website</a></li>
              <li><a href="<?= $h($brandCatalogueUrl) ?>" target="_blank" rel="noopener noreferrer">Full Product Catalogue</a></li>
              <li><a href="#branding">Branding Services</a></li>
              <li><a href="#trade-desk">Request a Quote</a></li>
            </ul>
          </div>

          <div class="footer-col">
            <h3>Branch &amp; Support</h3>
            <ul>
              <li><a href="https://wa.me/<?= $h($orderWhatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp <?= $h($orderWhatsappDisplay) ?></a></li>
              <li><a href="<?= $h($brandTelHref) ?>">Call <?= $h($brandPhone) ?></a></li>
              <li><a href="mailto:<?= $h($orderEmail) ?>"><?= $h($orderEmail) ?></a></li>
              <li><a href="#collection" id="footerOpenBagLink">Open Quote Bag</a></li>
            </ul>
          </div>
        </div>

        <div class="footer-socials" aria-label="Quick actions">
          <a href="#top" class="social-icon-link" aria-label="Back to top">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>
          </a>
          <a href="<?= $h($brandCatalogueUrl) ?>" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="Full Indigo Prints Catalogue">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/></svg>
          </a>
          <a href="mailto:<?= $h($brandEmail) ?>" class="social-icon-link" aria-label="Email <?= $h($brandName) ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
          </a>
          <a href="https://d26twfyyg2p8xh.cloudfront.net/catalogue/Diaries2027/index.html" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="2027 Digital Diaries Catalogue">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
          </a>
        </div>
      </div>

      <p class="footer-word" aria-hidden="true"><?= $h($brandShort) ?></p>

      <div class="footer-bottom">
        <p><?= $h($brandCopyright) ?></p>
        <div class="footer-meta">
          <span id="footerFxInfo">FX 1 ZAR = <?= $h(number_format((float) ($payload['fx_rate'] ?? 0), 4)) ?> <?= $h($currencyCode) ?></span>
          <span><?= $h($regionLabel) ?></span>
        </div>
      </div>
    </div>
  </footer>

  <!-- Product Quick-View Modal -->
  <div class="modal-backdrop" id="productModalBackdrop" hidden>
    <div class="modal-dialog" id="productModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
      <button type="button" class="modal-close-btn" id="modalCloseBtn" aria-label="Close product details">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
      </button>

      <div class="modal-body">
        <div class="modal-gallery">
          <div class="modal-main-frame">
            <img id="modalMainImg" src="" alt="" class="modal-main-img" />
          </div>
          <div class="modal-thumbs" id="modalThumbs"></div>
        </div>

        <div class="modal-details">
          <div class="modal-header-meta">
            <span class="modal-sku" id="modalSku"></span>
            <span class="modal-stock-pill" id="modalStockBadge"></span>
            <span class="modal-delta-pill" id="modalDeltaBadge" hidden></span>
          </div>
          <h2 class="modal-title" id="modalTitle"></h2>
          <div class="modal-price-row">
            <span class="modal-price" id="modalPrice"></span>
            <span class="modal-prev-price" id="modalPrevPrice" hidden></span>
          </div>
          <p class="modal-subtotal-line" id="modalSubtotalLine"></p>
          <p class="modal-description" id="modalDescription"></p>

          <dl class="modal-specs-grid" id="modalSpecsGrid"></dl>

          <div class="modal-branding-block">
            <p class="modal-block-label">Branding Methods</p>
            <div class="modal-methods" id="modalMethods"></div>
          </div>

          <div class="modal-actions">
            <div class="modal-qty-wrap">
              <label for="modalQtyInput" class="sr-only">Quantity</label>
              <input type="number" id="modalQtyInput" class="modal-qty-input" min="1" step="1" value="50" />
            </div>
            <button type="button" class="btn-obsidian modal-add-btn" id="modalAddToBagBtn">Add to Quote Bag</button>
            <a id="modalPdfLink" href="#" target="_blank" rel="noopener noreferrer" class="btn-outline-pill">Branding Spec PDF</a>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Quote Bag Slide-Over Drawer -->
  <div class="drawer-backdrop" id="quoteDrawerBackdrop" hidden></div>
  <aside class="quote-drawer" id="quoteDrawer" role="dialog" aria-modal="true" aria-labelledby="drawerTitle" hidden>
    <div class="drawer-header">
      <div>
        <h2 id="drawerTitle" class="drawer-title">Quote Bag (<?= $h($currencyCode) ?>)</h2>
        <p class="drawer-subtitle" id="drawerSubtitle">0 items selected</p>
      </div>
      <button type="button" class="drawer-close-btn" id="drawerCloseBtn" aria-label="Close Quote Bag">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
      </button>
    </div>

    <div class="drawer-items" id="drawerItems"></div>

    <div class="drawer-footer">
      <div class="drawer-totals">
        <div class="drawer-total-row">
          <span>Total Units</span>
          <strong id="drawerTotalUnits">0</strong>
        </div>
        <div class="drawer-total-row">
          <span>Estimated Cartons</span>
          <strong id="drawerTotalCartons">0</strong>
        </div>
        <div class="drawer-total-row drawer-total-grand">
          <span>Estimated Order Total</span>
          <strong id="drawerTotalAmount">-</strong>
        </div>
      </div>
      <p class="drawer-price-note" id="drawerPriceNote"><?= $h($brandCurrencyNote) ?> Live <?= $h($currencyCode) ?> pricing includes <?= $h(number_format($markupPercent, 0)) ?>% markup.</p>
      <div class="drawer-footer-actions">
        <button type="button" class="btn-obsidian" id="openOrderFormBtn">Place Order &amp; Email Quote</button>
        <button type="button" class="btn-whatsapp" id="whatsappQuoteBtn">Send on WhatsApp (<?= $h($orderWhatsappDisplay) ?>)</button>
        <button type="button" class="btn-outline-pill" id="copyQuoteBtn">Copy Quote Summary</button>
        <button type="button" class="btn-outline-pill" id="exportQuoteCsvBtn">Export Quote CSV</button>
      </div>
      <p class="drawer-feedback" id="drawerFeedback" role="status" aria-live="polite"></p>
    </div>
  </aside>

  <!-- Place Corporate Order Modal -->
  <div class="modal-backdrop" id="orderModalBackdrop" hidden>
    <div class="modal-dialog order-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="orderModalTitle">
      <button type="button" class="modal-close-btn" id="orderModalCloseBtn" aria-label="Close order form">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
      </button>

      <div id="orderFormPanel">
        <h2 id="orderModalTitle" class="modal-title">Place Corporate Diary Order</h2>
        <p class="modal-description">Submit your order to <?= $h($orderEmail) ?> and receive an instant reference for WhatsApp confirmation.</p>
        <div class="order-summary-strip" id="orderModalSummary"></div>

        <form id="orderForm" class="order-form-grid" novalidate>
          <div class="order-field">
            <label for="orderName">Full Name *</label>
            <input type="text" id="orderName" required autocomplete="name" placeholder="Tatenda Moyo" />
          </div>
          <div class="order-field">
            <label for="orderCompany">Company / Organization</label>
            <input type="text" id="orderCompany" autocomplete="organization" placeholder="Optional" />
          </div>
          <div class="order-field">
            <label for="orderEmail">Email Address *</label>
            <input type="email" id="orderEmail" required autocomplete="email" placeholder="you@company.co.zw" />
          </div>
          <div class="order-field">
            <label for="orderPhone">Phone / WhatsApp Number *</label>
            <input type="tel" id="orderPhone" required autocomplete="tel" placeholder="+263 77 ..." />
          </div>
          <div class="order-field order-field-full">
            <label for="orderBranding">Preferred Branding Method</label>
            <select id="orderBranding">
              <option value="Silk Screening (Default)">Silk Screening (Default)</option>
              <option value="Debossing">Debossing</option>
              <option value="Foiling">Foiling</option>
              <option value="Full Colour Print">Full Colour Print</option>
              <option value="Pspec Individual Naming">Pspec Individual Naming</option>
              <option value="Not sure, please advise">Not sure, please advise</option>
            </select>
          </div>
          <div class="order-field order-field-full">
            <label for="orderAddress">Delivery / Collection Address</label>
            <input type="text" id="orderAddress" autocomplete="street-address" placeholder="Street, suburb, city (or branch collection)" />
          </div>
          <div class="order-field order-field-full">
            <label for="orderNotes">Artwork or Order Notes</label>
            <textarea id="orderNotes" rows="2" placeholder="Logo colors, deadline, or individual name list details"></textarea>
          </div>
          <input type="text" id="orderWebsite" class="sr-only" tabindex="-1" autocomplete="off" aria-hidden="true" />
          <p class="order-form-error order-field-full" id="orderFormError" role="alert" hidden></p>
          <div class="order-field-full order-submit-row">
            <button type="submit" class="btn-obsidian" id="orderSubmitBtn">Submit Order</button>
          </div>
        </form>
      </div>

      <div id="orderSuccessPanel" class="order-success-panel" hidden>
        <span class="order-ref-badge" id="orderSuccessRef"></span>
        <h2 class="modal-title">Order Received</h2>
        <p class="modal-description" id="orderSuccessEmailNote"></p>
        <div class="order-success-actions">
          <a id="orderSuccessWhatsapp" href="https://wa.me/<?= $h($orderWhatsapp) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">Confirm on WhatsApp (<?= $h($orderWhatsappDisplay) ?>)</a>
          <button type="button" class="btn-outline-pill" id="orderSuccessDoneBtn">Done</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Floating WhatsApp Quick-Chat Button -->
  <a href="https://wa.me/<?= $h($orderWhatsapp) ?>?text=<?= rawurlencode("Hello {$brandName}, I would like to enquire about 2027 Corporate Diaries ({$currencyCode}).") ?>" target="_blank" rel="noopener noreferrer" class="floating-wa-btn" aria-label="Chat on WhatsApp <?= $h($orderWhatsappDisplay) ?>">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
    <span>WhatsApp</span>
  </a>

  <!-- Toast Notification -->
  <div class="toast" id="toast" role="status" aria-live="polite" hidden></div>

  <script>
    window.INITIAL_DATA = <?= json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  </script>
  <script src="app.js"></script>
</body>
</html>
