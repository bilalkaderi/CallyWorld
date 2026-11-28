# CallyWorld

CallyWorld is an online marketplace for calligraphy art. Calligraphers open a shop and list their pieces, buyers browse, rate and order them, couriers deliver the orders, and an admin moderates the whole platform.

Built with Laravel 9, MySQL and Bootstrap.

![CallyWorld homepage](docs/screenshots/home.png)

## Features

**Buyers**
- Browse products by category and search
- Product pages with sizes, prices, discounts, ratings and comments
- Wishlist, shopping cart and checkout (cash on delivery or card through Stripe)
- Rate products and artists, follow artists, report artists
- E-mail account verification

**Artists (suppliers)**
- Personal dashboard to add, edit and delete products, set stock and promotions
- Upload short videos of their work for the "Watch" feed
- Manage incoming orders: confirm, mark ready, or cancel
- Sales statistics, followers, and reporting or blocking abusive buyers

**Couriers**
- Separate login to see assigned deliveries and accept or decline them

**Admin**
- Dashboard with platform totals
- Manage suppliers, clients, products, categories, comments and ratings
- Track carts and orders, set delivery dates, send reminders to sellers
- Review user reports

## Screenshots

| Product page | Artist dashboard |
|---|---|
| ![Product page](docs/screenshots/product.png) | ![Artist dashboard](docs/screenshots/artist-dashboard.png) |

![Admin dashboard](docs/screenshots/admin-dashboard.png)

## Tech stack

- **Backend:** PHP 8, Laravel 9 (Eloquent, Blade, middleware, mail)
- **Database:** MySQL / MariaDB with Laravel migrations and seeders
- **Frontend:** Blade templates, Bootstrap 5, jQuery (AJAX), Chart.js
- **Payments:** Stripe PHP SDK

## Getting started

### Requirements

- PHP 8.0.2 or newer (tested with PHP 8.2) with the `pdo_mysql`, `fileinfo` and `openssl` extensions
- [Composer](https://getcomposer.org/download/)
- MySQL or MariaDB (XAMPP works fine on Windows)

Node.js is not needed: the compiled front-end assets are committed in `public/build`.

### Setup

```bash
git clone https://github.com/bilalkaderi/CallyWorld.git
cd CallyWorld

composer install
cp .env.example .env
php artisan key:generate
```

Create an empty database named `callyworld`. If your MySQL user or password differs from `root` with no password, update the `DB_*` values in `.env`. Then run:

```bash
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000.

### Demo accounts

The seeder creates these accounts. The password for all of them is `password`.

| Role | Login | Where to sign in |
|---|---|---|
| Admin | `admin@callyworld.test` | `/login` |
| Artist | `artist@callyworld.test` | `/login` |
| Buyer | `buyer@callyworld.test` | Sign-in form on the homepage |
| Courier | `courier` (username) | `/delivery/login` |

The seeder can be run again (`php artisan db:seed`) without creating duplicates.

### Optional configuration

- **E-mail:** by default, verification e-mails are written to `storage/logs/laravel.log` instead of being sent. Set the `MAIL_*` values in `.env` to send real mail.
- **Card payments:** add your Stripe test keys as `STRIPE_KEY` and `STRIPE_SECRET` in `.env`. Everything else works without them.

### Run the production build locally with Docker

```bash
cp .env.production.example .env.production   # set APP_KEY, DB_PASSWORD, and APP_URL=http://localhost:8080
docker compose --env-file .env.production up -d --build
```

## Deployment

See [DEPLOY.md](DEPLOY.md) for running CallyWorld on a VPS with Docker, on a container platform, or on shared hosting.

## Security

- Every route that changes data is a POST route covered by CSRF protection.
- Suppliers, buyers and couriers each have their own sign-in check (`auth`, `client` and `courier` middleware), and every action loads rows through the signed-in account, so changing an id in a request can't reach someone else's products, orders or comments.
- Prices and totals are always computed on the server from the product table.
- Database queries use bound parameters; user text is escaped wherever HTML is built on the server.
- Uploads must be real images or videos and get generated file names.
- Passwords are hashed, and sign-in forms are rate-limited.

## Project structure

```
app/Http/Controllers/   AdminController, UserController (artists), ClientController (buyers),
                        DeliveryController, PaymentController, HomeController, CustomAuthController
app/Http/Middleware/    EnsureClientIsSignedIn, EnsureCourierIsSignedIn, AdminMiddleware, ...
app/Models/             Eloquent models (Product, Cart, Order, Client, User, ...)
app/Services/           CartCheckout: prices the cart from the database and creates the orders
database/migrations/    Database schema
database/seeders/       Demo data
resources/views/        Blade templates (admin/, auth/, delivery/, errors/, storefront pages)
routes/web.php          All web routes, grouped by who may use them
tests/Feature/          Feature tests for sign-in, access control and checkout
Dockerfile, docker/     Production image (PHP 8.2 + Apache)
```

## Roadmap

- Move data access out of Blade views into controllers
- Store uploads on a cloud disk (S3 or similar) instead of `public/`

## Author

Bilal Kaderi
