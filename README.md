# SipTrack System — Setup Guide

## Requirements
- Laragon (Apache + PHP 8.x + MySQL)

---

## Setup Steps

### 1. Copy Files
Copy the entire `siptrack` folder to:
```
C:/laragon/www/siptrack/
```

### 2. Create the Database
1. Open your browser → go to `http://localhost/phpmyadmin`
2. Click **New** → create database named: `siptrack_db`
3. Click on `siptrack_db` → go to **Import** tab
4. Select the file `siptrack/database.sql` → click **Go**

### 3. Run the System
Open your browser → go to:
```
http://localhost/siptrack/
```

---

## Default Login Accounts

| Role    | Email                      | Password   |
|---------|----------------------------|------------|
| Barista | barista@siptrack.com       | password   |
| Manager | manager@siptrack.com       | password   |
| Owner   | owner@siptrack.com         | password   |

---

## System Features by Role

### Barista
- Point of Sale (POS) — take orders, process payments
- View own transaction history

### Manager
- Everything Barista can do
- Manage Inventory (add, edit, restock)
- Manage Menu Items
- Record Supplier Invoices
- View Financial Reports
- Manage Users

### Owner (Café Owner)
- Inventory view
- Supplier Invoices view
- Financial Reports (full dashboard + print/PDF)
- Transactions view

---

## File Structure
```
siptrack/
├── index.php           ← Login page
├── dashboard.php       ← Main dashboard
├── logout.php
├── database.sql        ← Run this in phpMyAdmin
├── includes/
│   ├── config.php      ← DB connection + session
│   └── sidebar.php     ← Navigation sidebar
├── css/
│   └── style.css       ← All styles
├── pages/
│   ├── pos.php         ← Point of Sale
│   ├── inventory.php   ← Inventory management
│   ├── menu.php        ← Menu management
│   ├── suppliers.php   ← Supplier invoices
│   ├── transactions.php← Transaction history
│   ├── reports.php     ← Financial reports
│   └── users.php       ← User management
└── api/
    └── txn_detail.php  ← Transaction detail API
```
