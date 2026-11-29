# SaigonBite OFDH - Team F3 - PHP + MySQL (XAMPP) application

PHP 8.0+, MySQL, **1 database: `saigonbitef3`**.

## How to run:
1. Open phpMyAdmin (http://localhost/phpmyadmin) > **Import** > choose `database/SaigonBiteF3.sql` > **Go**.
(XAMPP's default MySQL login is user `root` with an empty password, which is what `config.php` uses)
2. Open http://localhost/saigonbite/public/ (or http://localhost/saigonbite/).

## Demo accounts (password `demo1234` for all)
| Role | Login | Page |
|---|---|---|
| Local customer | `0901234567` or `an@example.com` | Discover, checkout, My orders, Saved addresses |
| Local customer | `0912345678` | same |
| Tourist | `john@example.com` | same, tourist payment option |
| Kitchen staff, Hub District 1 | `khoa@saigonbite.example` | Kitchen orders (UC4) |
| Kitchen staff, Hub Binh Thanh | `ha@saigonbite.example` | Kitchen orders |
| Shipper, Hub District 1 | `son@saigonbite.example` | Deliveries |
| Shipper, Hub Binh Thanh | `dat@saigonbite.example` | Deliveries |
| Office staff | `lan@saigonbite.example` | Complaints & refunds |
| Administrator | `mai@saigonbite.example` | Menu & brands (UC5) |
| Manager | `bao@saigonbite.example` | Reports (UC6) |

## Code structure (three layers of the design model)
| Folder | Layer |
|---|---|
| `public/index.php`, `src/Web/App.php`, `src/View/` | View: routing, pages, templates (`src/View/templates`), `public/assets/style.css` |
| `src/Controller/` | Controller: CustomerAccountController (UC1), OrderController (UC2, UC3, UC4), MenuItemController (UC5), ManagementReportController (UC6), AuthController |
| `src/Domain/` | Domain: Customer, Address, Hub, MenuItem, Voucher, Order (state machine), OrderLine, PriceCalculator, ManagementReport |
| `src/Repository/` | Data access (PDO prepared statements) |
| `src/Service/` | Payment service stub and notifier |
| `database/SaigonBiteF3.sql` | The single database script |
| `config.php` | Database login and the business values still to be confirmed with the client (fees, change window, overdue time) |

## Tests
The tests re-import `database/SaigonBiteF3.sql` before every test, so they **reset the sample data of `saigonbitef3`**. (open in saigonbite folder)
```
C:\xampp\php\php.exe tests\run.php      #all tests 
C:\xampp\php\php.exe tests\run.php T06  #1 test
```