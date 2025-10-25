#!/bin/bash

# Hotspot Billing Management System Setup Script
echo "🚀 Setting up Hotspot Billing Management System..."

# Check if Docker is installed
if ! command -v docker &> /dev/null; then
    echo "❌ Docker is not installed. Please install Docker first."
    exit 1
fi

if ! command -v docker-compose &> /dev/null; then
    echo "❌ Docker Compose is not installed. Please install Docker Compose first."
    exit 1
fi

# Create .env file if it doesn't exist
if [ ! -f .env ]; then
    echo "📝 Creating .env file..."
    cp env.example .env
    echo "✅ .env file created. Please edit it with your configuration."
fi

# Start Docker services
echo "🐳 Starting Docker services..."
docker-compose up -d

# Wait for services to be ready
echo "⏳ Waiting for services to be ready..."
sleep 30

# Install PHP dependencies
echo "📦 Installing PHP dependencies..."
docker-compose exec app composer install

# Generate application key
echo "🔑 Generating application key..."
docker-compose exec app php artisan key:generate

# Run database migrations
echo "🗄️ Running database migrations..."
docker-compose exec app php artisan migrate

# Seed the database
echo "🌱 Seeding the database..."
docker-compose exec app php artisan db:seed

# Set permissions
echo "🔐 Setting permissions..."
docker-compose exec app chown -R www-data:www-data /var/www/storage
docker-compose exec app chown -R www-data:www-data /var/www/bootstrap/cache
docker-compose exec app chmod -R 755 /var/www/storage
docker-compose exec app chmod -R 755 /var/www/bootstrap/cache

# Run tests
echo "🧪 Running tests..."
docker-compose exec app php artisan test

echo "✅ Setup complete!"
echo ""
echo "🌐 Access your application:"
echo "   API: http://localhost/api"
echo "   Health: http://localhost/api/health"
echo "   Grafana: http://localhost:3000 (admin/admin)"
echo "   Prometheus: http://localhost:9090"
echo ""
echo "👤 Default credentials:"
echo "   Admin: admin@hbms.local / admin123"
echo "   Operator: operator@hbms.local / operator123"
echo "   User: user@hbms.local / user123"
echo ""
echo "📚 Documentation: README.md"
echo "🔧 Configuration: .env"
echo ""
echo "Happy coding! 🎉"
