# Special Pets

Functional PHP, MySQL, HTML, CSS, and JavaScript website based on the provided pet clinic and grooming wireframe.

## Features

- Public home and about pages
- Client registration and login
- Pet profile management
- Grooming and vaccination booking
- Booking list with status updates
- Role-based dashboards for `client`, `staff`, `admin`, and `owner`
- Inventory management
- Client records and owner account management

## Setup

1. Create a MySQL database by importing [sql/schema.sql](/c:/Users/jaeymz/OneDrive/Documents/cacaptone/sql/schema.sql).
2. Update database credentials in [config.php](/c:/Users/jaeymz/OneDrive/Documents/cacaptone/config.php) if needed.
3. Serve the project with PHP, for example:

```powershell
php -S localhost:8000
```

4. Open `http://localhost:8000`.

## Seed Accounts

- Owner: `owner@specialpets.test`
- Admin: `admin@specialpets.test`
- Password for both: `password123`

Clients can also register from the site.
