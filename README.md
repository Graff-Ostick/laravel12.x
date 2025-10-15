# User Management API & Frontend

This is a Laravel-based project that provides a simple user management system. It includes a backend API for CRUD operations and a reactive frontend interface for displaying and managing users.

## Features

- **RESTful API**: A full suite of API endpoints to create, read, update, and delete users and their images.
- **Database Seeding**: Comes with a database seeder that generates 10,000 users and 100,000 user images for testing and demonstration.
- **Dynamic API Sorting**: The main user list endpoint (`GET /api/users`) supports dynamic sorting by `name`, `city`, and `images_count`.
- **AJAX-Powered Frontend**: A single-page interface built with vanilla JavaScript that communicates with the backend asynchronously.
- **Interactive Table**:
    - Displays users with their name, city, and image count.
    - Supports pagination.
    - Clickable table headers for sorting data without a page reload.
- **User Management**:
    - Create new users with an image upload.
    - Edit existing users' name and city, with an option to replace their image.
    - Delete users and their associated images from storage.

## Setup and Usage

Follow these steps to get the project up and running on your local machine.

### 1. Prerequisites
- PHP >= 8.2
- Composer
- A database (e.g., MySQL, PostgreSQL)

### 2. Installation
Clone the repository and install dependencies:
```bash
# Navigate into the project directory
cd your-project-directory

# Install PHP dependencies
composer install
```

### 3. Environment Configuration
Create your environment file and configure your database connection:
```bash
# Copy the example .env file
cp .env.example .env

# Generate a new application key
php artisan key:generate
```
Open the `.env` file and set your database credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, etc.).

### 4. Database and Seeding
Run the migrations to create the database tables and seed them with sample data:
```bash
# This command will create all tables and run the seeders
php artisan migrate --seed
```

### 5. Storage Link
Create the symbolic link so that uploaded images are publicly accessible:
```bash
php artisan storage:link
```

### 6. Running the Application
Start the local development server:
```bash
php artisan serve
```
The application will be available at `http://127.0.0.1:8000`.

You can access the main user interface by navigating to:
**[http://127.0.0.1:8000/users](http://127.0.0.1:8000/users)**

## API Endpoints

The following API endpoints are available:

| Method      | URI                  | Action                                      |
|-------------|----------------------|---------------------------------------------|
| `GET`       | `/api/users`         | Get a paginated list of users.              |
| `POST`      | `/api/users`         | Create a new user and upload an image.      |
| `GET`       | `/api/users/{user}`  | Get details for a single user.              |
| `PUT/PATCH` | `/api/users/{user}`  | Update a user's name, city, or image.       |
| `DELETE`    | `/api/users/{user}`  | Delete a user and their associated images.  |

### Sorting
The `GET /api/users` endpoint supports sorting via query parameters:
- `sort_by`: Column to sort by (`name`, `city`, `images_count`). Defaults to `images_count`.
- `sort_dir`: Sort direction (`asc` or `desc`). Defaults to `desc`.

**Example:** `GET /api/users?sort_by=name&sort_dir=asc`