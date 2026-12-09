# Indigo Prints 2027 Diaries — Zimbabwe & Zambia Subdomain Storefronts

Standalone PHP 8+ corporate diaries catalog branded for **Indigo Prints Zimbabwe** (`USD`) and **Indigo Prints Zambia** (`ZMW`), powered by automated **Trade Only Gifts** login sync, **live ZAR exchange-rate conversion**, **100% markup pricing**, **price-change tracking**, and a built-in **PHP Order & Email Server**.

## 1. Configure Credentials, Order Email & WhatsApp in `.env`
Open `.env` in the target subdomain folder:

```env
ORDER_EMAIL="spemediaapps@gmail.com"
ORDER_WHATSAPP="263776260360"
ORDER_WHATSAPP_DISPLAY="+263 77 626 0360"

TOG_EMAIL=your-trade-email@company.co.za
TOG_PASSWORD=your-trade-password
```

### Email Delivery Options (`lib/mailer.php`)
- **On cPanel / Linux hosting**: Leave `SMTP_HOST=` blank to use PHP's built-in `mail()` automatically.
- **On local Windows/Mac or Gmail SMTP**: Set `SMTP_HOST=smtp.gmail.com`, `SMTP_PORT=587`, `SMTP_USER=spemediaapps@gmail.com`, `SMTP_PASS=<Gmail App Password>`, `SMTP_ENCRYPTION=tls`.
- Every order (`api/order.php`), quote enquiry (`api/enquiry.php`), and email attempt (`storage/mail_log.json`) is also logged safely on disk inside `storage/` (blocked from public web access via `.htaccess` and `router.php`).

## 2. API Endpoints
- `GET /api/products.php` — Public synced product catalog & live FX rates (`100%` markup, no wholesale costs exposed)
- `POST /api/sync.php` — Triggers on-demand Trade Only Gifts price & stock sync
- `POST /api/order.php` — Validates & stores corporate orders (`storage/orders.json`), emails `ORDER_EMAIL` + customer confirmation, and returns WhatsApp confirmation URL
- `POST /api/enquiry.php` — Stores quote desk enquiries (`storage/enquiries.json`) and emails `ORDER_EMAIL`

## 3. Run Locally & Deploy to cPanel
```bash
php -S 127.0.0.1:8765 router.php
```
For cPanel, upload the folder contents to your subdomain root (`diaries.indigoprints.co.zw` or `diaries.indigoprints.com.zm`), keep `.htaccess` in place, and add a 15-minute cron job on `sync.php`:
```bash
*/15 * * * * /usr/local/bin/php /home/YOUR_CPANEL_USER/diaries.indigoprints.co.zw/sync.php >/dev/null 2>&1
```
