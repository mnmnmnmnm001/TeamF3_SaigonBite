# SaigonBite - Team F3 - PHP + MySQL application

PHP 8.0+, MySQL 8.0.16+ or MariaDB 10.2+, 1 database: saigonbitef3

## How to run locally:
0. Copy this folder to `C:\xampp\htdocs\` and **rename it `saigonbite`** (the URLs below use that name).
1. In phpMyAdmin (http://localhost/phpmyadmin), create and select a database named `saigonbitef3`.
2. Choose **Import**, select `database/SaigonBiteF3.sql`, then click **Go**.
   (XAMPP's default MySQL login is user `root` with an empty password.)
3. Open http://localhost/saigonbite/public/ (or http://localhost/saigonbite/).
   The SQL script sets the MySQL session time zone to +07:00 and the application does the same (`timezone` in `config.php`),
   so order times, the change window and the report periods agree on any server.

## Live public link: 
https://saigonbitef3.wasmer.app/
## Wireframe (figma) link: 
https://www.figma.com/design/YIkUH5MEywz6gZiayZOLAS/SaigonBite_F3?node-id=0-1&t=T2kK1Rp2U7hug8Cd-1
## Prototype (figma) link: 
https://www.figma.com/proto/YIkUH5MEywz6gZiayZOLAS/SaigonBite_F3?node-id=9-6&p=f&t=v6mfRA0eHpqBw7bP-1&scaling=scale-down&content-scaling=fixed&page-id=0%3A1&starting-point-node-id=9%3A6&show-proto-sidebar=1
## Video link: 
https://drive.google.com/file/d/1e90qQejLz_b_3LOrHFJKQ25RafPjVIw7/view

## Demo accounts (password `demo1234` for all)
| Role | Login | Page |
|---|---|---|
| Local customer | `0901234567` or `an@example.com` | Discover, checkout, My orders, Saved addresses |
| Local customer | `0912345678` | same |
| Tourist | `john@example.com` | same, tourist payment option |
| Kitchen staff, Hub District 1 | `khoa@saigonbite.example` | Kitchen orders (UC4) |
| Kitchen staff, Hub Binh Thanh | `ha@saigonbite.example` | Kitchen orders |
| Shipper | `son@saigonbite.example` | Deliveries from any hub |
| Shipper | `dat@saigonbite.example` | Deliveries from any hub |
| Office staff | `lan@saigonbite.example` | Complaints & refunds |
| Administrator | `mai@saigonbite.example` | Menu & brands (UC5) |
| Manager | `bao@saigonbite.example` | Reports (UC6) |

Voucher codes:

| Code | Discount | Minimum order |
|---|---|---:|
| `WELCOME10` | 10% off (max 30,000 VND) | 100,000 VND |
| `FREESHIP15K` | 15,000 VND off | 80,000 VND |
| `SAIGON20` | 20% off (max 40,000 VND) | 150,000 VND |
| `LUNCH10K` | 10,000 VND off | 60,000 VND |
| `BITE25` | 25% off (max 50,000 VND) | 200,000 VND |

`SUMMER5` is expired.

## Code structure (three layers of the design model)
| Folder | Layer |
|---|---|
| `public/index.php`, `src/Web/App.php`, `src/View/` | View: routing, pages, templates (`src/View/templates`), `public/assets/style.css` |
| `src/Controller/` | Controller: CustomerAccountController (UC1), OrderController (UC2, UC3, UC4 and prepare / mark ready), MenuItemController (UC5), ManagementReportController (UC6), AuthController. Extra features beyond the six analysed use cases: DeliveryController (shipper), OrderTrackingController (track, receipt, rating), ComplaintController (complaint and refund decision) |
| `src/Domain/` | Domain: Customer, Address, Hub, MenuItem, Voucher, Order (state machine), OrderLine, PriceCalculator, ManagementReport |
| `src/Repository/` | Data access (PDO prepared statements) |
| `src/Service/` | Payment service stub (`FakePaymentGateway`) and notifier stub: messages to customers and kitchens are only collected in memory, nothing is sent |
| `database/SaigonBiteF3.sql` | The single database script |
| `config.php` | Database login and the business values still to be confirmed with the client (fees, change window, overdue time) |

## Tests
The tests recreate the configured test database and re-import `database/SaigonBiteF3.sql` before every test, so they **reset the sample data**.
```
C:\xampp\php\php.exe tests\run.php            #all tests
C:\xampp\php\php.exe tests\run.php T06        #1 test
C:\xampp\php\php.exe tests\run.php --verbose  #also prints the actual result text 
C:\xampp\php\php.exe tests\integration.php    #the 15-step integrated scenario
```
