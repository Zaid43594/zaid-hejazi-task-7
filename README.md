## Setup

```bash
git clone <repository-url> && cd <repository-folder>
composer install
cp .env.example .env
php artisan key:generate        # fills APP_KEY
php artisan jwt:secret          # fills JWT_SECRET
# edit .env: DB_DATABASE / DB_USERNAME / DB_PASSWORD (create an empty database first)
php artisan migrate:fresh --seed   # tables + permissions + roles + demo data
php artisan serve               # http://localhost:8000
```

The API base URL is `http://localhost:8000/api`.

## Demo accounts

Login with **phone + password** at `POST /api/login`.

| Role          | Phone        | Password        | Notes                                           |
|---------------|--------------|-----------------|-------------------------------------------------|
| super-admin   | 0500000001   | ChangeMe@12345  | Main admin (protected from role changes)        |
| receptionist  | 0500000201   | Password@123    |                                                 |
| doctor        | 0500000101   | Password@123    | Dr. Ahmed Khalid, 30 min, Orthodontics + Implants. Sun/Tue 10-16, Wed 09-12 + 16-20 |
| doctor        | 0500000102   | Password@123    | Dr. Sara Alali, 45 min, Pediatric Dentistry. Sun/Tue 10-16 |
| doctor        | 0500000103   | Password@123    | Dr. Khalid Alnemr, 30 min, Oral Surgery         |
| patient       | 0500000301   | Password@123    | Mohammed Alsalem                                |
| patient       | 0500000302   | Password@123    | Noura Alqahtani                                 |
| patient       | 0500000303   | Password@123    | Omar Alharbi - **restricted** for 2 weeks       |

## Testing with Postman

Import `postman/dental-clinic.postman_collection.json` (and optionally `postman/local.postman_environment.json`).
Set the collection variable `booking_date` to a future Sunday (`YYYY-MM-DD`), then run folder **1 - Authentication** first: each login request stores its JWT in a collection variable.
Then run folders 2 to 5 in order. Every request has saved example responses (success and error cases).

## Response format

Every response (success or error) has the same shape:

```json
{ "success": true, "message": "...", "data": {}, "errors": null }
```

| Code | Meaning                                    |
|------|--------------------------------------------|
| 401  | Missing / invalid token                    |
| 403  | Missing permission or not the owner        |
| 404  | Resource not found                         |
| 409  | Conflict (slot already booked)             |
| 422  | Validation error or business rule violated |

## Project documents

- `ANALYSIS.md` - requirements analysis (written before the code)
- `ERD.png` - entity relationship diagram
- `postman/` - Postman collection and environment