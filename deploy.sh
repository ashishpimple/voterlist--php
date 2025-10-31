#!/bin/bash

# Deployment script for Voter API Project

echo "🚀 Starting Voter API Deployment..."

# Check if .env exists
if [ ! -f .env ]; then
    echo "📝 Creating .env file from env.example..."
    cp env.example .env
    echo "✅ .env file created. Please update it with your configuration."
fi

# Check if Docker is running
if ! docker info > /dev/null 2>&1; then
    echo "❌ Docker is not running. Please start Docker first."
    exit 1
fi

# Stop existing containers
echo "🛑 Stopping existing containers..."
docker-compose down

# Build and start containers
echo "🏗️  Building and starting containers..."
docker-compose up -d --build

# Wait for MySQL to be ready
echo "⏳ Waiting for MySQL to be ready..."
sleep 10

# Install Composer dependencies
echo "📦 Installing PHP dependencies..."
docker-compose exec -T php composer install --no-interaction

# Create necessary directories
echo "📁 Creating necessary directories..."
mkdir -p docker/nginx/logs
chmod -R 755 docker/nginx/logs

# Check service status
echo "🔍 Checking service status..."
docker-compose ps

echo ""
echo "✅ Deployment completed!"
echo ""
echo "🌐 Services:"
echo "   API:        http://localhost:8080"
echo "   phpMyAdmin: http://localhost:8081"
echo ""
echo "📋 Useful commands:"
echo "   View logs:    docker-compose logs -f"
echo "   Stop:         docker-compose down"
echo "   Restart:      docker-compose restart"
echo "   Shell access: docker-compose exec php bash"
echo ""

