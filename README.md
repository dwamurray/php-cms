# MyPHP CMS

A lightweight content management system built with plain PHP and MySQL.

## Features

**Public site**
- Homepage with featured post, search, category filter, pagination
- Single post view with tags and featured image
- Tag archive pages

**Admin area** (login required)
- Dashboard with stats
- **Posts list** — filter by status/search, edit & delete
- Create / edit posts with **Trumbowyg WYSIWYG** (inline image upload)
- **Featured image** upload per post
- Category management
- User management (admins)
- Profile (username, email, password)
- **Comments** on posts (logged-in users only)
- **Activity log** (real table, shown on dashboard)

## Requirements

- PHP 8.0+ (uses `match`, `str_starts_with`, typed helpers)
- MySQL 5.7+ / MariaDB
- Apache with `mod_rewrite` (optional, for clean URLs)
- PHP `fileinfo` extension (for image MIME checks)

## Setup

1. Copy the local config and set your database credentials:

```bash
cp config.local.php.example config.local.php
```

`config.local.php` is not committed. `config.php` loads it at startup.

2. Open the site. If the database named in `config.local.php` does not exist, or it exists but has no tables, the first request creates it, builds the tables, and adds the default admin user. The MySQL user needs permission to create that database. If it does not, create the empty database yourself and reload, or import `index.sql`.

3. Ensure `uploads/` is writable by the web server:

```bash
chmod 755 uploads
```

4. Point your web server at this folder (or use PHP’s built-in server):

```bash
cd php-cms
php -S localhost:8080
```

5. Open http://localhost:8080

**Default login:** `admin` / `admin123`

## Image uploads

- **In-content images:** Trumbowyg toolbar → upload button (create/edit post)
- **Featured image:** file field on create/edit; shown on homepage cards and the post page
- Endpoint: `admin/upload.php` (editors only; JSON for Trumbowyg)
- Allowed types: JPEG, PNG, GIF, WebP · max 5MB
- Files stored under `/uploads`; PHP execution blocked via `.htaccess`

## Project layout

```
php-cms/
├── admin/
│   ├── dashboard.php
│   ├── login.php
│   ├── upload.php       ← image upload API
│   ├── profile.php
│   ├── users.php
│   ├── categories.php
│   └── posts/
│       ├── index.php
│       ├── create.php   ← Trumbowyg + featured image
│       ├── edit.php
│       └── delete.php
├── templates/
├── static/css/style.css
├── uploads/             ← uploaded images
├── auth.php
├── config.php           ← app settings (safe to commit)
├── config.local.php.example
├── index.php
├── post_view.php
├── tag_view.php
├── register.php
├── logout.php
├── index.sql
└── .htaccess
```

## Notes

- Password hashing uses PHP `password_hash` / `password_verify`
- Prepared statements throughout (PDO)
- Editors can only manage their own posts; admins can manage everything
- Editor HTML is sanitized with an allowlist on save and display
- Existing databases: `ensureSchema()` auto-adds the `featured_image` column on first request


## Security (production)

- Public registration is **disabled** (`ALLOW_PUBLIC_REGISTRATION`). Create users under **Admin → Users**.
- CSRF tokens on all state-changing forms and image uploads.
- Rate limits on login and comments (file-based under `cache/ratelimit/`).
- Security headers: CSP, X-Frame-Options, nosniff, Referrer-Policy, HSTS when HTTPS.
- Session cookies: HttpOnly, SameSite=Lax, Secure on HTTPS.
- Stronger HTML sanitization for post content (DOM allowlist).
- Public homepage/post data cached ~60s in `cache/`; purged on content changes.
- Change the default admin password immediately. Use a non-root DB user in production.

## License

This project is [MIT](LICENSE).

Bundled libraries keep their own licenses. HTML Purifier is LGPL-2.1 (`vendor/htmlpurifier/LICENSE`). jQuery and Trumbowyg are MIT (`static/vendor/`).

