# 📦 Inventory Management System

A simple, user-friendly inventory management system built with **PHP (PDO)** and **MySQL**, featuring role-based accounts, a live dashboard, master data management, and a responsive Bootstrap 5 interface.

## ✨ Features

- 🔐 **Authentication & security** — login, first-login email setup, forced password change for new accounts, forgot-password flow with single-use tokens, online/offline status tracking
- 👥 **User management (admin)** — create Manager/Staff/Viewer accounts with temporary passwords, change roles, reset passwords, force logout, delete accounts
- 📊 **Dashboard** — welcome hero, live clock, stats cards, real-time user status (auto-refreshes every 5 seconds via JSON API)
- 🗂 **Master data** — Categories, Units, Locations, Suppliers, Customers, and Items (with search & filters)
- 🎭 **Role hierarchy** — Admin &gt; Manager &gt; Staff &gt; Viewer (Admin/Manager can manage data; Staff/Viewer are view-only)
- 📱 **Responsive UI** — mobile-first layout with sticky navbar, hamburger menu, and card views

## 🧰 Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8 (PDO, prepared statements) |
| Database | MySQL / MariaDB (InnoDB, utf8mb4) |
| Frontend | Bootstrap 5.3 (CDN), vanilla JS |
| Server | Apache (XAMPP) with mod_rewrite clean URLs |

## 🚀 Installation (XAMPP)

1. Clone this repository into `C:\xampp\htdocs\inventory-system`
2. Start **Apache** and **MySQL** in the XAMPP Control Panel
3. Open **phpMyAdmin** → **SQL** tab → paste the contents of `INVENTORY_SYSTEM_DATABASE.sql` → **Go**
4. Visit `http://localhost/inventory-system/`

### Default Admin Account

| Username | Password |
|---|---|
| `Admin` | `Admin123` |

> On first login you will be asked to set your personal email and choose a new password.

## 🔑 Roles

| Role | Capabilities |
|---|---|
| **Admin** | Everything, including user management |
| **Manager** | Manage master data (items, categories, etc.) |
| **Staff** | View-only on master data |
| **Viewer** | Read-only |

## 📁 Project Structure

```
├── index.php              # Entry point (login page)
├── config/db.php          # Database connection & app settings
├── includes/              # Auth guards, helpers, shared layout
├── auth/                  # Login, logout, first-login, password flows
├── pages/                 # Dashboard, profile, users, master data
├── api/                   # JSON endpoints (live user status)
├── assets/                # CSS
├── uploads/               # Profile pictures (avatars)
└── INVENTORY_SYSTEM_DATABASE.sql
```

## 📄 License

[MIT](LICENSE)
