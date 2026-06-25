# MockMyData.com

A fast, no-login web utility for developers to parse raw, messy data and instantly generate clean JSON API endpoints for prototyping.

## 🚀 Features
* **Drag-and-Drop**: Easily upload CSV or raw data.
* **Instant API**: Generates a unique, expiring endpoint for your data.
* **Security**: IP-based rate limiting (5 req/min) to prevent abuse.
* **Modern UI**: Clean interface built with glassmorphic design principles.

## 🛠 Tech Stack
* **Frontend**: HTML5, CSS3 (Custom Glassmorphic Design)
* **Backend**: PHP 8+
* **Database**: MySQL (via XAMPP)

## 📋 How to Run Locally
1. Clone this repository into your XAMPP htdocs folder.
2. Ensure Apache and MySQL are running.
3. Import the schema.sql file into phpMyAdmin.
4. Update db.php with your local database credentials.

## 🛡 Security and Production Deployment
* **Error Handling**: Detailed database errors are logged internally; users receive generic, safe messages.
* **Rate Limiting**: Protects the API from spam and automated abuse.
* **HTTPS Requirement**: Deploying with SSL is recommended to encrypt data in transit.
* **Routine Maintenance**: Configure cleanup.php as a Cron Job to manage database bloat.

## 📝 License
This project is open-source and intended for developer prototyping.

<img width="1516" height="820" alt="image" src="https://github.com/user-attachments/assets/63de5aa3-4393-4029-8cb8-6f98bb7b1555" />
