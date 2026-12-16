# Notice2Action Backend API Documentation

PHP & MySQL backend service for the Notice2Action Android application.

---

## 📁 Project Directory Structure

```
notice2action_backend/
├── auth/
│   ├── login.php             # User login endpoint
│   ├── signup.php            # User registration endpoint
│   ├── reset_password.php    # Password reset endpoint
│   └── delete_account.php    # Account & profile deletion
├── config/
│   └── config.php            # MySQL database connection & CORS configuration
├── postman/
│   └── collections/
│       └── Notice2Action_API.postman_collection.json # Ready-to-import Postman collection
├── profile/
│   ├── profile.php           # Fetch profile (GET ?user_id=)
│   ├── profile_fetch.php     # Fetch profile (POST { user_id })
│   ├── profile_add.php       # Add profile details & image (Multipart)
│   └── profile_edit.php      # Edit profile details & image (JSON / Multipart)
├── uploads/
│   └── profiles/             # Directory for uploaded user avatars
└── notice2action.sql         # Database schema and seed data
```

---

## 🗄️ Database Setup (MySQL)

1. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) or MySQL CLI.
2. Import `notice2action.sql`:
   - Creates database `notice2action`
   - Creates table `users` (`id`, `name`, `email`, `password`, `created_at`)
   - Creates table `profiles` (`user_id`, `image_path`, `role`, `phone`, `address`, `created_at`, `updated_at`) with foreign key constraint referencing `users(id)` with `ON DELETE CASCADE`.

---

## 🚀 API Endpoints Overview

Base URL: `http://localhost/notice2action_backend`  
*(On Android Emulator use: `http://10.0.2.2/notice2action_backend`)*

### 1. Authentication Endpoints

#### `POST /auth/signup.php`
Registers a new user and automatically initializes their profile record.

- **Headers:** `Content-Type: application/json`
- **Request Body:**
```json
{
  "name": "Maya Chen",
  "email": "maya.chen@northbridge.example",
  "password": "password123",
  "role": "Student - Northbridge College"
}
```
- **Success Response (201 Created):**
```json
{
  "success": true,
  "message": "Registration successful",
  "user": {
    "id": 1,
    "name": "Maya Chen",
    "email": "maya.chen@northbridge.example",
    "role": "Student - Northbridge College"
  }
}
```

#### `POST /auth/login.php`
Validates credentials and returns user details along with profile data.

- **Headers:** `Content-Type: application/json`
- **Request Body:**
```json
{
  "email": "maya.chen@northbridge.example",
  "password": "password123"
}
```
- **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Login successful",
  "user": {
    "id": 1,
    "name": "Maya Chen",
    "email": "maya.chen@northbridge.example",
    "role": "Student - Northbridge College",
    "image_path": null,
    "phone": null,
    "address": null,
    "created_at": "2026-10-27 11:11:46"
  }
}
```

#### `POST /auth/reset_password.php`
Resets the user's password using their email address.

- **Headers:** `Content-Type: application/json`
- **Request Body:**
```json
{
  "email": "maya.chen@northbridge.example",
  "password": "newpassword123"
}
```
- **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Password reset successfully"
}
```

#### `POST /auth/delete_account.php`
Permanently deletes the user account and associated profile and avatar files.

- **Headers:** `Content-Type: application/json`
- **Request Body:**
```json
{
  "user_id": 1
}
```
- **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Account deleted successfully"
}
```

---

### 2. Profile Endpoints

#### `GET /profile/profile.php?user_id=1`
Retrieves user and profile details via GET.

- **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Profile retrieved successfully",
  "user": {
    "id": 1,
    "name": "Maya Chen",
    "email": "maya.chen@northbridge.example",
    "role": "Student - Northbridge College",
    "image_path": null,
    "phone": null,
    "address": null,
    "created_at": "2026-10-27 11:11:46",
    "updated_at": "2026-10-27 11:11:46"
  }
}
```

#### `POST /profile/profile_fetch.php`
Retrieves user and profile details via POST.

- **Headers:** `Content-Type: application/json`
- **Request Body:**
```json
{
  "user_id": 1
}
```
- **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Profile retrieved successfully",
  "profile": {
    "id": 1,
    "name": "Maya Chen",
    "email": "maya.chen@northbridge.example",
    "role": "Student - Northbridge College",
    "image_path": null,
    "phone": null,
    "address": null,
    "created_at": "2026-10-27 11:11:46",
    "updated_at": "2026-10-27 11:11:46"
  }
}
```

#### `POST /profile/profile_edit.php` (JSON or Multipart)
Updates profile text details (Full Name, Role, Email, Phone, Address) and optionally uploads a new profile image.

- **JSON Body:**
```json
{
  "user_id": 1,
  "name": "Maya Chen",
  "role": "Student - Northbridge College",
  "phone": "+1-555-0199",
  "address": "Northbridge Campus Hall B"
}
```
- **Multipart Form-Data:**
  - `user_id`: `1`
  - `role`: `Student - Northbridge College`
  - `image`: *(file attachment: .jpg, .png, .webp)*

- **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Profile updated successfully",
  "profile": {
    "id": 1,
    "name": "Maya Chen",
    "email": "maya.chen@northbridge.example",
    "role": "Student - Northbridge College",
    "image_path": "uploads/profiles/1793079706_test_avatar.png",
    "phone": "+1-555-0199",
    "address": "Northbridge Campus Hall B",
    "created_at": "2026-10-27 11:11:46"
  }
}
```

---

## 📮 Postman Collection

Import the preconfigured Postman collection directly:
`postman/collections/Notice2Action_API.postman_collection.json`
- Includes pre-configured environment variables `base_url` and `user_id`.
- Covers both happy paths and error cases.
