# Hotspot Billing & Management System (HBMS)

A comprehensive time-based WiFi hotspot billing and management system built with Laravel, featuring RADIUS integration, payment processing, and real-time monitoring.

## Features

### Core Functionality
- **Time-based Billing**: Prepaid and postpaid billing models with configurable rates
- **RADIUS Integration**: Full FreeRADIUS support for authentication and accounting
- **Session Management**: Real-time session tracking and control
- **Payment Processing**: Multiple payment gateways (Stripe, Bank APIs, Mobile Money)
- **Voucher System**: Generate and manage time-based vouchers
- **Admin Dashboard**: Comprehensive monitoring and management interface

### Security & Monitoring
- **Role-based Access Control**: Admin, operator, and user roles
- **Audit Logging**: Complete activity tracking
- **Rate Limiting**: API protection and abuse prevention
- **Real-time Monitoring**: Prometheus metrics and Grafana dashboards
- **Centralized Logging**: ELK stack integration

### Payment Integration
- **Stripe Integration**: Credit card payments with webhooks
- **Bank API Integration**: Direct bank payment processing
- **Mobile Money**: M-Pesa and other mobile payment systems
- **Reconciliation**: Automated payment matching and reporting

## Architecture

```
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   Frontend      │    │   Laravel API   │    │   FreeRADIUS    │
│   (Vue/React)   │◄──►│   (PHP 8.1+)    │◄──►│   (Auth/ACCT)   │
└─────────────────┘    └─────────────────┘    └─────────────────┘
                              │
                              ▼
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   MySQL/PostgreSQL │    │   Redis Cache   │    │   Payment APIs  │
│   (Primary DB)     │◄──►│   (Sessions)    │◄──►│   (Stripe/Bank) │
└─────────────────┘    └─────────────────┘    └─────────────────┘
```

## Quick Start

### Prerequisites
- Docker and Docker Compose
- Git
- 4GB+ RAM recommended

### Installation

1. **Clone the repository**
```bash
git clone <repository-url>
cd wifimaina
```

2. **Environment Setup**
```bash
cp env.example .env
# Edit .env with your configuration
```

3. **Start the services**
```bash
docker-compose up -d
```

4. **Install dependencies and setup database**
```bash
# Install PHP dependencies
docker-compose exec app composer install

# Generate application key
docker-compose exec app php artisan key:generate

# Run migrations
docker-compose exec app php artisan migrate

# Seed the database
docker-compose exec app php artisan db:seed
```

5. **Access the application**
- API: http://localhost/api
- Admin Dashboard: http://localhost/admin
- Grafana: http://localhost:3000 (admin/admin)
- Prometheus: http://localhost:9090

### Default Credentials

**Admin User:**
- Email: admin@hbms.local
- Password: admin123

**Operator User:**
- Email: operator@hbms.local
- Password: operator123

**Test User:**
- Email: user@hbms.local
- Password: user123

## API Documentation

### Authentication Endpoints
- `POST /api/login` - User login
- `POST /api/register` - User registration
- `POST /api/logout` - User logout
- `GET /api/profile` - Get user profile

### Session Management
- `GET /api/sessions` - Get user sessions
- `GET /api/sessions/active` - Get active sessions
- `POST /api/sessions/{id}/terminate` - Terminate session
- `POST /api/sessions/redeem-voucher` - Redeem voucher

### Payment Processing
- `POST /api/payments/initiate` - Initiate payment
- `GET /api/payments/status/{id}` - Check payment status
- `GET /api/payments/history` - Payment history

### RADIUS Integration
- `POST /api/radius/auth` - RADIUS authentication
- `POST /api/radius/acct` - RADIUS accounting
- `POST /api/radius/disconnect` - Force disconnect

### Admin Endpoints
- `GET /api/admin/dashboard` - Dashboard statistics
- `GET /api/admin/users` - User management
- `GET /api/admin/sessions` - Session management
- `POST /api/admin/vouchers` - Create vouchers
- `GET /api/admin/reports` - Generate reports

## Configuration

### Environment Variables

```env
# Database
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=hbms
DB_USERNAME=hbms_user
DB_PASSWORD=hbms_password

# RADIUS Configuration
RADIUS_SECRET=testing123
RADIUS_HOST=freeradius
RADIUS_PORT=1812

# Payment Gateways
STRIPE_KEY=your_stripe_key
STRIPE_SECRET=your_stripe_secret
BANK_API_URL=your_bank_api_url
BANK_API_KEY=your_bank_api_key

# System Settings
SYSTEM_CURRENCY=USD
MAX_CONCURRENT_SESSIONS=1
SESSION_TIMEOUT=3600
```

### RADIUS Configuration

The system includes FreeRADIUS configuration for:
- User authentication
- Session accounting
- Real-time session control
- CoA (Change of Authorization) support

### Payment Gateway Setup

1. **Stripe**: Configure your Stripe keys and webhook endpoints
2. **Bank API**: Set up your bank's API credentials
3. **Mobile Money**: Configure M-Pesa or other mobile payment systems

## Monitoring & Observability

### Metrics
- Active sessions count
- User registration rate
- Payment success rate
- System performance metrics

### Logging
- Structured JSON logs
- Centralized with ELK stack
- Audit trail for all actions

### Alerts
- High error rates
- Payment failures
- System resource usage
- Security events

## Development

### Running Tests
```bash
docker-compose exec app php artisan test
```

### Code Quality
```bash
docker-compose exec app ./vendor/bin/pint
docker-compose exec app ./vendor/bin/phpstan
```

### Database Migrations
```bash
docker-compose exec app php artisan migrate
docker-compose exec app php artisan migrate:rollback
```

## Production Deployment

### Security Checklist
- [ ] Change default passwords
- [ ] Configure SSL/TLS certificates
- [ ] Set up firewall rules
- [ ] Enable rate limiting
- [ ] Configure backup strategy

### Performance Optimization
- [ ] Enable Redis caching
- [ ] Configure database indexes
- [ ] Set up CDN for static assets
- [ ] Configure load balancing

### Monitoring Setup
- [ ] Configure Prometheus alerts
- [ ] Set up Grafana dashboards
- [ ] Configure log aggregation
- [ ] Set up health checks

## API Examples

### User Login
```bash
curl -X POST http://localhost/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"user@hbms.local","password":"user123"}'
```

### Start Session
```bash
curl -X POST http://localhost/api/radius/auth \
  -H "Content-Type: application/json" \
  -d '{"username":"user@hbms.local","password":"user123"}'
```

### Initiate Payment
```bash
curl -X POST http://localhost/api/payments/initiate \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"amount":10.00,"gateway":"stripe"}'
```

## Support

For technical support and documentation:
- Check the API documentation at `/api/docs`
- Review the admin manual in `/docs/admin`
- Contact support at support@hbms.local

## License

This project is licensed under the MIT License - see the LICENSE file for details.

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests
5. Submit a pull request

## Roadmap

- [ ] Mobile app integration
- [ ] Advanced analytics
- [ ] Multi-tenant support
- [ ] API rate limiting
- [ ] Advanced reporting
- [ ] SMS notifications
- [ ] Email notifications
- [ ] Social login integration
