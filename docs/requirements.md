# Multi Tenant SaaS POS

Actually have two applications logically.

## SaaS Provider Admin

- It has it's own separate module. It code and logic will be in the module/Admin.

Provider Admin
│
├── Dashboard
├── Tenants
├── Users
├── Plans
├── Features
├── Add-ons
├── Subscriptions
├── Invoices
├── Payments
├── Coupons
├── Usage
├── Subscription Events
└── System Settings

## Tenant POS - Use by client's users

- It will be access by api. It UI in separate repo. It's logic and code will be in the default laravel structure.

Dashboard
│
├── POS
├── Products
├── Inventory
├── Purchases
├── Sales
├── Customers
├── Suppliers
├── Reports
├── Users
└── Settings


# Layer 1 — SaaS/Tenant

Tenant
User
Subscription
Plan
Feature
Usage
Invoice
Payment

# Layer 2 — Business

Location
Warehouse
Cash Register
Employees
Customers
Suppliers

# Layer 3 — POS/Inventory

Product
Variant
Purchase
Stock Layer
Stock Movement
Sale
Sale Item
Payment
Return

--- New Requirements 20-11-2026 -------

# Add Items Module For raw materials

items added just like product but the items used only for supplier raw item purchase.

# Add Items Purchase Order
add items purchase just like product purchase. Add payments record system for the purchase order. Generate invoice, payment can be done multiple times for the single po invoice. So export the invoice along with payment details

- Add supplier ledger report
- Add supllier payments reoort. by date range
- Add supplier due payments report. Analyse al that can be done by single report using filter (completed, due, partial etc)

# New Sale Interface
Sale can be done by new interface which is like exisitng purchase. Because some client may not use POS to sale items. So in this interface will be helpful

# User Menu name becomes staff

# Saff Salary
Add staff salary daily, weekly, monthly system

- If salary is fixed for daily/monthly/weekly then assigned it for future generate
- If salary is weekly interface should give option which month whick week. When select week number, system should automatically generate start and end date.
- If salary is uncertain interface should be given option to enter the salary amount
- Add salary report monthly/weekly/date range
- Add staff wise salry report. Filter by staff, date etc.

# Note
add note options. Client may use it for general purpose.

