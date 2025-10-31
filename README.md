# Voter API Project

A RESTful API for managing and searching voter data with support for Excel/CSV file uploads.

## Features

- 🔍 Search voters by ID, name, mobile number
- 📊 Fetch voter data with pagination
- 📤 Upload Excel/CSV files and convert to JSON
- 🌐 UTF-8 support for Marathi text
- 🔒 Prepared statements for SQL injection protection
- 🍃 **MongoDB support** - Use MongoDB as an alternative database
- 🗄️ **Dual database** - Both MySQL and MongoDB available

## API Endpoints

### 1. Fetch Voter Data
```
GET /fetch_voter_data.php
POST /fetch_voter_data.php
```

**Query Parameters:**
- `query` - Search term
- `search_field` - Field to search (voter_id, name, mobile_number)
- `limit` - Results per page (default: 100, max: 1000)
- `offset` - Pagination offset
- `order_by` - Sort by field (sr_no, name, age, house_no)
- `sort` - Sort order (ASC/DESC)

**Additional Filters:**
- `house_no` - Filter by house number
- `gender` - Filter by gender (M/F/Male/Female/पुरुष/स्त्री)
- `age_min` - Minimum age
- `age_max` - Maximum age

### 2. Get Voter by ID
```
GET /get_voter_by_id.php?id=EPIC123
GET /get_voter_by_id.php?epic_id=EPIC123
```

### 3. Fetch Voter Data (MongoDB)
```
GET /fetch_voter_data_mongo.php
POST /fetch_voter_data_mongo.php
```

Same parameters as MySQL version, but uses MongoDB backend.

### 4. Upload Excel/CSV to JSON
```
POST /upload_xlsx_to_json.php
```

**Form Data:**
- `file` - Excel/CSV file (multipart/form-data)
- `limit` - Max rows to return (default: 1000)
- `sheet` - Sheet name/index (for Excel)
- `has_header` - First row is header (default: true)
- `delimiter` - CSV delimiter (default: ,)

## Deployment Options

### Option 1: Docker Compose (Recommended)

#### Prerequisites
- Docker
- Docker Compose

#### Quick Start

1. **Clone/Download the project**
   ```bash
   cd voter_api_project
   ```

2. **Copy environment file**
   ```bash
   cp env.example .env
   ```

3. **Edit .env file** (optional - defaults work for development)
   ```bash
   nano .env
   ```

4. **Start the services**
   ```bash
   docker-compose up -d
   ```

5. **Install PHP dependencies**
   ```bash
   docker-compose exec php composer install
   ```

6. **Access the API**
   - API: http://localhost:8080
   - phpMyAdmin (MySQL): http://localhost:8081
   - Mongo Express (MongoDB): http://localhost:8082

#### Stop Services
```bash
docker-compose down
```

#### View Logs
```bash
docker-compose logs -f
```

#### Rebuild Containers
```bash
docker-compose up -d --build
```

### Option 2: Manual Setup

#### Prerequisites
- PHP 8.0+
- MySQL 8.0+
- Nginx/Apache
- Composer

#### Installation Steps

1. **Install Composer dependencies**
   ```bash
   composer install
   ```

2. **Configure database**
   - Create MySQL database: `voter_new`
   - Update `db_connect.php` or set environment variables

3. **Configure web server**
   - Point document root to project directory
   - Ensure PHP-FPM is running
   - Set upload_max_filesize = 50M in php.ini

4. **Set permissions**
   ```bash
   chmod -R 755 /path/to/project
   ```

## Environment Variables

Create a `.env` file in the project root:

```env
# MySQL
DB_HOST=mysql
DB_USER=root
DB_PASSWORD=1234
DB_NAME=voter_new

# MongoDB
MONGO_HOST=mongodb
MONGO_PORT=27017
MONGO_DB=voter_db
MONGO_USER=
MONGO_PASSWORD=

# Ports
HTTP_PORT=8080
HTTPS_PORT=8443
DB_PORT=3306
PHPMYADMIN_PORT=8081
MONGO_EXPRESS_PORT=8082
```

## Database Setup

1. **Access phpMyAdmin** (if using Docker)
   - URL: http://localhost:8081
   - Username: root
   - Password: (from .env)

2. **Import your voter data**
   - Upload Excel file or import SQL dump
   - Table should have columns: COL 1, COL 2, COL 3, COL 5, COL 6, COL 7, COL 9

## Development

### Project Structure
```
voter_api_project/
├── db_connect.php              # MySQL connection
├── db_connect_mongo.php         # MongoDB connection
├── fetch_voter_data.php         # Main API endpoint (MySQL)
├── fetch_voter_data_mongo.php   # Main API endpoint (MongoDB)
├── get_voter_by_id.php         # Get single voter
├── upload_xlsx_to_json.php     # File upload endpoint
├── docker/                     # Docker configs
│   ├── nginx/
│   ├── php/
│   └── mysql/
├── composer.json               # PHP dependencies
├── docker-compose.yml          # Docker services
├── Dockerfile                  # PHP container
└── README.md                   # This file
```

### Testing API Endpoints

**Test fetch voter data:**
```bash
curl "http://localhost:8080/fetch_voter_data.php?query=ABC123&search_field=voter_id"
```

**Test get by ID:**
```bash
curl "http://localhost:8080/get_voter_by_id.php?id=EPIC123"
```

**Test file upload:**
```bash
curl -X POST -F "file=@data.xlsx" http://localhost:8080/upload_xlsx_to_json.php
```

## Troubleshooting

### Database Connection Issues
- Check `.env` file exists and has correct credentials
- Verify MySQL container is running: `docker-compose ps`
- Test connection: `docker-compose exec mysql mysql -u root -p`

### Upload File Size Issues
- Increase `upload_max_filesize` in `docker/php/php.ini`
- Increase `client_max_body_size` in `docker/nginx/nginx.conf`
- Restart containers: `docker-compose restart`

### Permission Issues
- Check file permissions: `ls -la`
- Fix permissions: `chmod -R 755 .`

## Production Deployment

1. **Update .env for production**
   - Use strong database passwords
   - Set `APP_ENV=production`
   - Configure proper domain names

2. **Enable HTTPS**
   - Add SSL certificates to nginx config
   - Update ports in docker-compose.yml

3. **Backup database regularly**
   ```bash
   docker-compose exec mysql mysqldump -u root -p voter_new > backup.sql
   ```

4. **Monitor logs**
   ```bash
   docker-compose logs -f nginx php mysql
   ```

## License

This project is open source and available for use.

## Support

For issues or questions, please check the code comments or create an issue in the repository.

