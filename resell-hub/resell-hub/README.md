# ♻️ ReSell Hub — A Second-Hand Marketplace

A local-community (college / city) marketplace for **used items** — books, mobiles, furniture, bikes — with a **Fair Price Guide**, **Make an Offer**, **admin approval workflow** and **Seller Trust Badges**.

> Deals are completed **in person (cash on meet)** — no online payments, by design.

---

## ✨ Features

| # | Feature | Where to see it |
|---|---------|-----------------|
| 1 | **Fair Price Guide** — “Average price for this category & condition: ₹X” with a *Good Deal / Fair / Overpriced* label (single `SQL AVG()` query) | Any product page |
| 2 | **Make an Offer** — buyer offers below list price, seller accepts/rejects, buyer gets a bell notification; accepted offer becomes the order price | Product page → seller *Offers* |
| 3 | **Item Condition Checklist** — seller ticks *working / no scratches / bill / warranty / box*; buyers see green ✔ and red ✘ | Product add form → product page |
| 4 | **Seller Trust Badge** — 🥇 Gold (>4★ & 10+ deals), 🥈 Silver (3–4★ & 3+ deals), 🥉 Bronze (below that), 🌱 New | Seller card on every product |
| 5 | **Wishlist with Price-Drop Alert** — seller lowers price → wishlisting buyers get a bell alert | Customer *Wishlist* |
| 6 | **Report Fake Listing** — customer reports with a reason; admin dismisses / removes listing / blocks seller | Product page → admin *Reports* |
| 7 | **Mark as Sold** — sold items vanish from search but stay in seller history | Seller *My Listings / Orders* |
| 8 | **Notification Bell** — red unread count, stored in DB, polled every 30 s | Top bar (all roles) |
| 9 | **City Filter & Smart Search** — live search-as-you-type + filters (category, city, price, condition) + sort | Home page |
| 10 | **Admin Dashboard Charts** — listings per category, new users per week, sold items per month (Chart.js, bundled locally — works offline) | Admin dashboard |

Every listing waits for **admin approval** before it goes live. Blocked sellers cannot log in and their listings disappear from search.

---

## 🛠 Tech Stack

- **Frontend:** HTML, CSS (Flexbox + Grid, responsive), vanilla JavaScript (form validation, image preview, live search, bell polling)
- **Backend:** PHP 8 (sessions, file upload, **PDO prepared statements** everywhere, bcrypt passwords)
- **Database:** MySQL / MariaDB (XAMPP + phpMyAdmin)
- **Charts:** Chart.js (bundled in `assets/js/chart.umd.min.js` — no internet needed)
- **Notifications:** in-app only (bell icon, stored in DB)
- **Payment:** not included — deals are closed in person (cash on meet)

---

## 📁 Project File Structure

```
resell-hub/
├── index.php                    # Marketplace — search, filter, sort (public)
├── product.php                  # Product detail: fair price, checklist, offer,
│                                #   wishlist, order request, report
├── notifications.php            # Notification bell page (all roles)
│
├── config/
│   └── database.php             # PDO connection (XAMPP defaults, env-overridable)
│
├── includes/
│   ├── auth.php                 # Sessions, login guards, role checks, url()
│   ├── functions.php            # Helpers: badges, fair price, notifications, UI
│   ├── header.php               # Navbar + bell + flash messages
│   └── footer.php               # Footer + main.js
│
├── auth/
│   ├── login.php                # Login (all roles) + demo accounts box
│   ├── register.php             # Register as customer or seller
│   └── logout.php
│
├── customer/
│   ├── wishlist.php             # Wishlist with price-drop alerts
│   ├── orders.php               # Order history + cancel + rate seller
│   └── review.php               # Rate seller 1–5 ★ after a completed deal
│
├── seller/
│   ├── dashboard.php            # Stats, badge, latest offers
│   ├── products.php             # My listings: edit / mark sold / delete
│   ├── product-form.php         # Add / edit listing (photo + checklist)
│   ├── offers.php               # Accept / reject offers
│   ├── orders.php               # Confirm sale / cancel order requests
│   └── reviews.php              # My ratings + badge progress
│
├── admin/
│   ├── index.php                # Dashboard with 3 Chart.js charts
│   ├── listings.php             # Approve / reject / delete listings
│   ├── users.php                # Block / unblock / delete users
│   ├── categories.php           # Add / edit / delete categories
│   ├── reports.php              # Review reported listings
│   └── orders.php               # View all orders
│
├── api/
│   ├── search-suggest.php       # Live search JSON endpoint
│   └── notification-count.php   # Bell unread-count polling endpoint
│
├── assets/
│   ├── css/style.css            # Whole design system (responsive)
│   ├── js/main.js               # Validation, image preview, live search, polling
│   ├── js/admin-charts.js       # Dashboard charts
│   └── js/chart.umd.min.js      # Chart.js (bundled, MIT license)
│
├── uploads/                     # Product photos (seed photos included)
│
└── database/
    └── resell_hub.sql           # Full schema + demo data (import this)
```

---

## 🚀 Setup (XAMPP)

1. **Install XAMPP** and start **Apache** + **MySQL** from the control panel.
2. Copy the whole `resell-hub` folder to `C:\xampp\htdocs\` (so it becomes `C:\xampp\htdocs\resell-hub`).
3. Open **phpMyAdmin** → `http://localhost/phpmyadmin`
   → **Import** → choose `database/resell_hub.sql` → **Go**.
   (This creates the `resell_hub` database, all 10 tables and demo data.)
4. Open **`http://localhost/resell-hub/`** in your browser. Done!

> Different MySQL credentials? Edit `config/database.php` (defaults are XAMPP's `root` / empty password).

### 🔑 Demo accounts

| Role | Email | Password |
|------|-------|----------|
| Admin | `admin@resellhub.test` | `admin123` |
| Seller (Silver 🥈 badge) | `rohan@resellhub.test` | `seller123` |
| Seller (Gold 🥇 badge, 10 deals) | `meera@resellhub.test` | `seller123` |
| Seller (Bronze 🥉 badge) | `aisha@resellhub.test` | `seller123` |
| Customer | `neha@resellhub.test` | `customer123` |
| Customer | `arjun@resellhub.test` | `customer123` |

*Blocked account to test unblocking: `spam@resellhub.test` (customer123).*

---

## 🗄 Database Tables (10)

| Table | Purpose |
|-------|---------|
| `users` | All accounts — `role` column: admin / seller / customer, `status`: active / blocked |
| `categories` | Admin-managed categories (used by filters & fair-price averages) |
| `products` | Listings with price, condition, city, photo, moderation status, `sold_at` |
| `product_checklist` | The 5 condition ticks per product (working, scratches, bill, warranty, box) |
| `offers` | Buyer offers — pending / accepted / rejected |
| `orders` | Order requests — `final_price` = listed price **or** accepted offer |
| `wishlist` | Buyer wishlists (triggers price-drop alerts) |
| `reviews` | 1–5 ★ rating per completed order (one per order) |
| `reports` | Fake-listing reports with admin resolution actions |
| `notifications` | In-app bell messages with `is_read` flag |

---

## 🎬 5-Minute Demo Script

1. **Customer** (neha) — browse, search “iphone”, notice the *Overpriced 🔴* tag vs the Galaxy M32’s *Good Deal 🟢*. Open a product → see the Fair Price Guide, checklist ticks/crosses, seller badge.
2. **Customer** — make an offer on the iPhone, add the HP laptop to wishlist, report a listing.
3. **Seller** (aisha) — see the bell 🔔, open *Offers*, accept/reject Diya’s ₹16,500 iPhone offer.
4. **Seller** (rohan) — edit the cycle’s price down → Kunal (wishlist) gets a **price-drop alert**.
5. **Admin** — approve the 2 pending listings, resolve the open report (remove listing / block seller), watch the dashboard charts, block/unblock a user.
6. **Full deal loop** — seller confirms the accepted-offer order → item auto-marked **Sold** → hidden from search → customer rates the seller ★ → seller’s badge updates.

---

## 📝 Notes

- All queries use **PDO prepared statements**; passwords are hashed with `password_hash()` (bcrypt).
- Chart.js is bundled locally, so the dashboard works without internet.
- CSRF protection, email verification and pagination are natural future improvements (kept out to stay beginner-friendly).
- File upload: JPG/PNG/WEBP/GIF, max 3 MB, stored in `uploads/` with a random name.

**Built with PHP • MySQL • Chart.js — for a college mini-project.**
