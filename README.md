# Transaction Management & Reconciliation System

## 🚀 Complete Production-Ready Fintech Platform

### Features
- ✅ User Authentication & Role-Based Access (Admin/Business)
- ✅ Wallet Management with Concurrency Control
- ✅ Transaction Processing with Idempotency
- ✅ Anomaly Detection (Duplicates, Spikes, Frequency)
- ✅ Audit Logging


## 📦 Installation

### Prerequisites
- PHP 8.2+
- MySQL 8.0+
- Redis
- Composer

### Setup Steps

```bash
# 1. Clone and install
git clone https://github.com/fiyinfholuwa/orbit_assessment_olasope_fiyinfoluwa.git
cd transaction-system
composer install

# 2. Environment configuration
cp .env.example .env
php artisan key:generate

# 3. Configure database in .env
DB_DATABASE=transaction_system
DB_USERNAME=root
DB_PASSWORD=root

# 4. Run migrations
php artisan migrate

# 5. Seed performance data (optional)
php artisan db:seed --class=PerformanceDataSeeder


# 7. Start server
php artisan serve