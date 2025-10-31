# MongoDB Atlas Setup Guide

## MongoDB Atlas Connection

This project supports MongoDB Atlas connection using connection string format.

## Configuration Steps

1. **Create `.env` file** (copy from `env.example`):
   ```bash
   cp env.example .env
   ```

2. **Update `.env` file** with your MongoDB Atlas credentials:
   ```env
   MONGO_CONNECTION_STRING=mongodb+srv://hosteluser:<db_password>@cluster0.ezzkjmw.mongodb.net/?appName=Cluster0
   MONGO_PASSWORD=your_actual_password_here
   MONGO_DB=voter_db
   ```

3. **Replace `<db_password>` with your actual password**:
   - The connection string contains a placeholder `<db_password>`
   - Set `MONGO_PASSWORD` in `.env` file
   - The code will automatically replace `<db_password>` with your actual password

## Example Configuration

```env
# MongoDB Atlas Connection
MONGO_CONNECTION_STRING=mongodb+srv://hosteluser:<db_password>@cluster0.ezzkjmw.mongodb.net/?appName=Cluster0
MONGO_PASSWORD=MySecurePassword123
MONGO_DB=voter_db
```

## How It Works

- The connection string format: `mongodb+srv://hosteluser:<db_password>@cluster0.ezzkjmw.mongodb.net/?appName=Cluster0`
- The code automatically replaces `<db_password>` with the value from `MONGO_PASSWORD` environment variable
- Final connection string: `mongodb+srv://hosteluser:MySecurePassword123@cluster0.ezzkjmw.mongodb.net/?appName=Cluster0`

## Testing Connection

After setting up, test the connection:

```bash
# Test MongoDB API endpoint
curl "http://localhost:8080/fetch_voter_data_mongo.php?action=count"
```

## Using Local MongoDB (Alternative)

If you want to use local MongoDB instead of Atlas, comment out `MONGO_CONNECTION_STRING` and use:

```env
# Local MongoDB
MONGO_HOST=mongodb
MONGO_PORT=27017
MONGO_DB=voter_db
MONGO_USER=
MONGO_PASSWORD=
```

## Security Notes

- **Never commit `.env` file** to version control
- Keep your MongoDB password secure
- Use strong passwords for production
- The `.env` file is already in `.gitignore`

