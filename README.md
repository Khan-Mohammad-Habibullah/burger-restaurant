# Burger restaurant website with online ordering

A complete website for a burger restaurant. Customers order from the menu to eat in or take away, and staff manage orders and the menu in an admin panel. It runs on ordinary web hosting: upload the files, open one setup page, and the site is live.

The sample brand is **Gnista Burgers**. You can change the name, texts, menu, hours and prices in the admin panel without touching code.

## What customers get

- **No app and no account.** Customers order in the browser on their phone, at the table or on the way.
- **Eat here or take away.** For eat here, customers can enter a table number so you bring the food over, or leave it empty and collect at the counter. For take away, they choose "as soon as possible" or a pickup time.
- **Build your burger.** Customers can tap any ingredient to leave it off and add extras such as bacon or extra cheese. They can also turn a burger into a meal, choosing a side and a drink with clear price differences.
- **Drawings made from the ingredients.** Items without a photo get a cross-section drawing built from their ingredient list. Leave off the pickles and they disappear from the drawing.
- **Allergens and diet filters.** The menu shows all 14 EU allergens. Customers can hide anything containing a given allergen, or show only vegetarian, vegan or gluten-free items.
- **Climate label and calories** on every item, as MAX does.
- **Live order page.** After ordering, customers see their number and a progress bar (received, being made, ready) that updates by itself. The page turns green and the phone vibrates when the food is ready.
- **Feedback.** After collecting, customers can rate the order (1–5) and leave a comment for the kitchen.
- **Order the same again** with one tap.
- **Correct Swedish VAT on the receipt.** Eat here and take away use separate rates (12% and 6% from 1 April 2026 to 31 December 2027). You can change them in Settings.

## What staff get (admin panel at `/admin/`)

- **Kitchen screen:** new orders appear automatically, with an optional chime. Tap "Start making", then "Mark ready", then "Collected". Orders waiting more than 15 minutes are highlighted.
- **Pause online orders** with one button when the kitchen is full.
- **Customer screen** (`/board.php`): open it full-screen on a TV in the restaurant. It shows the numbers being made and the numbers ready to collect.
- **Burgers, meals and add-ons:** create, edit and delete them. Upload photos, set prices, allergens, calories and climate impact. Tap "Mark sold out" for anything that runs out during the day.
- **Overview:** today's orders and sales, the last 7 days, best sellers, customer ratings and the full order history.
- **Settings:** opening hours (including closing after midnight), VAT, preparation time, payment text, restaurant details and a notice banner.
- **Staff logins:** add and remove staff accounts and change passwords.
- **Printable order tickets.**

## Security

- Passwords are stored as bcrypt hashes. Sign-in is locked for 15 minutes after 5 wrong attempts, and the response doesn't reveal whether a username exists.
- Every form and admin action is protected against cross-site request forgery (CSRF).
- All database queries use prepared statements, so SQL injection is not possible.
- Everything customers type is escaped before it's shown, which protects against cross-site scripting (XSS).
- A strict Content Security Policy is in place. The site loads no third-party scripts, fonts or trackers.
- **Prices are always calculated on the server.** Changing the price in the browser has no effect.
- **Photo uploads are re-drawn** as fresh images with random names, so a disguised file can't get through. PHP cannot run in the uploads folder.
- The database, config file and program code can't be downloaded. Hidden files and folder listings are blocked.
- Admin sessions use HttpOnly and SameSite cookies, are renewed at sign-in, time out, and end on every device when the password changes.
- **GDPR:** customer names, phone numbers and notes are deleted automatically after 30 days (you can change this). IP addresses are stored only as a scrambled hash for 2 days, for spam protection. There are no tracking cookies, and a privacy page is included.
- Online orders are rate-limited, and a hidden field catches spam bots.

## Put it live (about 10 minutes)

**You need** web hosting with PHP 8.0 or newer. Almost every host has it, including one.com, Loopia, Binero, Hostinger, Inleed and any cPanel host. The built-in database needs nothing else. You can use MySQL or MariaDB instead if you prefer.

1. **Download the files.** On GitHub, click **Code → Download ZIP** and unzip it.
2. **Upload** everything inside the folder, including the hidden `.htaccess` files, to your domain's web folder (often `public_html` or `www`). Use your host's file manager or an FTP program such as FileZilla.
3. **Turn on HTTPS** (a free SSL certificate) in your hosting control panel.
4. **Open** `https://yourdomain.se/install.php`. Fill in the restaurant name and choose an admin username and password. Tick "Add a sample menu" if you want something to start from. Click **Create my website**.
5. **Check Settings** in the admin panel: opening hours, VAT, payment text, address and organisation number. Then edit the menu.

The installer locks itself once it has run. Your site is live.

**Optional, recommended:** once HTTPS works, open `.htaccess` and remove the `#` in front of the two "Force HTTPS" lines.

**If `install.php` says a folder can't be written to,** give the `data` and `uploads` folders write permission (755 or 775) in your file manager.

## Every day

- Sign in at `https://yourdomain.se/admin/` on the kitchen tablet. The Orders page is the kitchen screen. Tap "Turn on sound for new orders" once each time you open it.
- Open `https://yourdomain.se/board.php` on the TV for customers.
- Customers **pay at the counter** (the text is set in Settings). Ring the order up on your till as usual.
- Put a small card with the web address or a QR code and the table number on each table.

## Backups

- **Built-in database:** download the `data` folder regularly. It holds the database and the config file. Keep it private, because it contains the site secret.
- **MySQL:** use your host's backup or export the database in phpMyAdmin.
- Download the `uploads` folder too if you added photos.

## Updating the site

Upload the new files over the old ones, **except** the `data` and `uploads` folders. Your menu, orders and settings stay.

## Hosting with nginx (VPS)

Most shared hosts use Apache and read `.htaccess` automatically. On nginx, add these rules:

```nginx
location ~ ^/(app|data)/ { deny all; }
location ~ /\.(?!well-known) { deny all; }
location ~ \.(sqlite|sqlite-wal|sqlite-shm|log|md|sql)$ { deny all; }
location ^~ /uploads/ {
    location ~ \.php$ { deny all; }
    add_header X-Content-Type-Options nosniff;
}
location ~ \.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
}
```

**Behind Cloudflare or a load balancer:** open `data/config.php` after installing and set `'trusted_proxy_header' => 'HTTP_X_FORWARDED_FOR'`. Visitors' real addresses are then used for spam protection, and HTTPS is detected correctly. Only do this if the site really is behind a proxy.

## Not included yet

- **Online card or Swish payment.** Orders are paid at the counter. Online payment needs an agreement with a payment provider (for example Stripe, Swish Handel or Klarna) and their API keys, and can be added later.
- **Delivery.** Ordering is for eat here and take away only.
- **Swedish translation of the customer pages.** The customer pages are in English for now. You enter menu items in whatever language you like.

## Files

```
index.php        Menu and ordering
checkout.php     Checkout (validates and prices every order on the server)
track.php        Live order status, feedback, order again
board.php        Order number screen for the restaurant TV
privacy.php      Privacy page (GDPR)
install.php      One-time setup; locks itself after use
admin/           Admin panel (orders, overview, menu, settings, account)
api/             Order status and board data (no personal data)
app/             Program code (never served to visitors)
data/            Database and config (created by install.php; never served)
uploads/         Menu photos (re-encoded; scripts can't run here)
assets/          CSS, JavaScript, self-hosted fonts, icon
```

Fonts: Big Shoulders Display and Atkinson Hyperlegible Next, both under the SIL Open Font License (see `assets/fonts`).
