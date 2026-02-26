# CloudFront + ALB + ECS - Laravel Demo Application

A production-ready Laravel application configured for deployment on AWS with CloudFront CDN, Application Load Balancer (ALB), and Elastic Container Service (ECS) on EC2 instances.

## 🚀 Features

- ✅ **CloudFront CDN Integration** - Global edge locations for content delivery
- ✅ **Application Load Balancer** - Automatic load distribution and routing
- ✅ **ECS on EC2** - Container orchestration and auto-scaling
- ✅ **HTTPS Enforced** - Automatic HTTPS redirect in production
- ✅ **Health Checks** - Built-in health check endpoint for ALB
- ✅ **Docker Ready** - Complete Docker setup with all necessary configurations
- ✅ **Production Security Headers** - Security best practices implemented
- ✅ **Database Ready** - RDS MySQL integration
- ✅ **Caching** - Redis/ElastiCache integration
- ✅ **Compression** - Gzip compression for optimal performance
- ✅ **Modern UI** - Beautiful, responsive welcome page

## 📋 Requirements

### For Local Development
- Docker & Docker Compose
- PHP 8.3 (if developing without Docker)
- Composer
- Node.js & npm

### For AWS Deployment
- AWS Account with EC2, RDS, ECS, ALB, and CloudFront access
- AWS CLI configured
- ECR repository for Docker images

## 🏗️ Project Structure

```
cloudfront-demo/
├── app/                         # Application code
├── bootstrap/                   # Bootstrap files
├── config/                      # Configuration files
├── database/
│   ├── migrations/              # Database migrations
│   ├── seeders/                 # Database seeders
│   └── factories/               # Model factories
├── docker/
│   ├── apache/
│   │   ├── site.conf            # Apache VirtualHost configuration
│   │   └── uploads.ini          # PHP upload limits
│   └── start.sh                 # Container startup script
├── public/                      # Public assets
├── resources/
│   ├── css/                     # CSS files
│   ├── js/                      # JavaScript files
│   └── views/                   # Blade templates
├── routes/                      # Route definitions
├── storage/                     # Application storage
├── tests/                       # Test files
├── Dockerfile                   # Docker image definition
├── docker-compose.yml           # Docker Compose configuration
├── DEPLOYMENT.md                # AWS deployment guide
└── README.md                    # This file
```

## 🚀 Quick Start

### Local Development with Docker

```bash
# Clone repository
git clone <repository-url>
cd cloudfront-demo

# Copy environment file
cp .env.example .env

# Generate application key
docker-compose run app php artisan key:generate

# Start containers
docker-compose up -d

# Run migrations
docker-compose exec app php artisan migrate

# Install frontend dependencies
docker-compose exec app npm install

# Build frontend assets
docker-compose exec app npm run build

# Access application
# http://localhost
```

### Without Docker

```bash
# Install PHP dependencies
composer install

# Install Node dependencies
npm install

# Build assets
npm run build

# Generate key
php artisan key:generate

# Run migrations
php artisan migrate

# Start development server
php artisan serve
```

## 🔧 Configuration

### Environment Variables

Key environment variables for production:

```env
# Application
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database (RDS)
DB_CONNECTION=mysql
DB_HOST=your-rds-endpoint.rds.amazonaws.com
DB_DATABASE=cloudfront_db

# Cache (Redis/ElastiCache)
CACHE_STORE=redis
REDIS_HOST=your-elasticache-endpoint.cache.amazonaws.com

# AWS
AWS_REGION=us-east-1
AWS_BUCKET=your-s3-bucket
```

See `.env.example` for all available configuration options.

### Docker Configuration

- **Dockerfile**: Multi-stage PHP 8.3 with Apache
- **Apache Config**: Site configuration with CloudFront header handling
- **PHP Config**: Upload limits and session security settings
- **Start Script**: Database migrations and cache clearing

## 📊 Key Endpoints

- **`GET /`** - Welcome page with environment information
- **`GET /health`** - Health check endpoint for ALB (returns JSON)
- **`GET /dashboard`** - Application dashboard (requires authentication)
- **`GET /login`** - Authentication login
- **`GET /register`** - User registration

## 🔐 Security Features

### HTTPS Enforcement
```php
// app/Providers/AppServiceProvider.php
if ($this->app->environment('production')) {
    URL::forceScheme('https');
}
```

### Headers Configuration (Apache)
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `X-XSS-Protection: 1; mode=block`
- `Referrer-Policy: strict-origin-when-cross-origin`

### Session Security
- Secure cookies enabled
- HTTPOnly flag enabled
- SameSite=Lax configured

## 🚀 Deployment to AWS

### Quick Deployment Steps

```bash
# 1. Build and push Docker image
docker build -t cloudfront-demo:latest .
docker tag cloudfront-demo:latest <account-id>.dkr.ecr.<region>.amazonaws.com/cloudfront-demo:latest
docker push <account-id>.dkr.ecr.<region>.amazonaws.com/cloudfront-demo:latest

# 2. Create ECS cluster and service
aws ecs create-cluster --cluster-name cloudfront-demo-cluster
# ... (See DEPLOYMENT.md for full instructions)

# 3. Configure CloudFront distribution
# ... (See DEPLOYMENT.md for full instructions)

# 4. Run database migrations
aws ecs execute-command --cluster cloudfront-demo-cluster \
  --task <task-id> --container cloudfront-demo \
  --command "php artisan migrate --force" --interactive
```

See [DEPLOYMENT.md](./DEPLOYMENT.md) for detailed AWS deployment instructions.

## 📈 Performance

### Optimization Features

1. **CloudFront Caching**
   - Static assets: 1 year TTL
   - HTML pages: 1 hour TTL
   - API: No caching

2. **Compression**
   - Gzip compression enabled in Apache
   - Deflate compression configured

3. **Browser Caching**
   - Cache-Control headers set
   - ETag support enabled

4. **Database**
   - Redis caching for sessions and cache
   - Query optimization recommendations

## 📊 Monitoring

### CloudWatch Integration
```bash
# View logs
aws logs tail /ecs/cloudfront-demo --follow

# Set up alarms
aws cloudwatch put-metric-alarm \
  --alarm-name cloudfront-demo-4xx-errors \
  --alarm-description "Alert on 4xx errors" \
  --metric-name 4XXCount \
  --namespace AWS/CloudFront
```

### Health Checks
- ALB health check: `/health` endpoint
- Check interval: 30 seconds
- Failure threshold: 3 checks

## 🧪 Testing

```bash
# Run tests
docker-compose exec app php artisan test

# Run specific test
docker-compose exec app php artisan test tests/Feature/ProfileTest.php

# Generate test coverage
docker-compose exec app php artisan test --coverage
```

## 🔄 Continuous Integration

Example GitHub Actions workflow for deployment:

```yaml
name: Deploy to ECS
on:
  push:
    branches: [main]

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v2
      - uses: aws-actions/configure-aws-credentials@v1
      - run: |
          docker build -t cloudfront-demo:${{ github.sha }} .
          docker push ...
          aws ecs update-service --force-new-deployment ...
```

## 📚 Documentation

- [AWS ECS Guide](./DEPLOYMENT.md) - Complete AWS deployment instructions
- [Laravel Documentation](https://laravel.com/docs)
- [Docker Documentation](https://docs.docker.com/)
- [AWS CloudFront Docs](https://docs.aws.amazon.com/cloudfront/)

## 🐛 Troubleshooting

### Health Check Failing

```bash
# Check logs
docker-compose logs app

# Test endpoint
docker-compose exec app curl http://localhost/health
```

### Database Connection Issues

```bash
# Check database
docker-compose exec mysql mysql -uroot -proot -e "SHOW DATABASES;"

# Run migrations
docker-compose exec app php artisan migrate
```

### Cache Issues

```bash
# Clear cache
docker-compose exec app php artisan cache:clear
docker-compose exec app php artisan config:cache

# Monitor CloudFront
aws cloudfront list-invalidations --distribution-id <id>
```

## 📝 License

This project is open-sourced software licensed under the MIT license.

## 🤝 Contributing

Pull requests are welcome. For major changes, please open an issue first to discuss what you would like to change.

## 📧 Support

For issues and questions:
1. Check [DEPLOYMENT.md](./DEPLOYMENT.md) for AWS-specific guidance
2. Check [Laravel docs](https://laravel.com/docs)
3. Open an issue on the repository

## 🎯 Next Steps

1. **Local Development**: Run `docker-compose up -d`
2. **Configure AWS**: Follow [DEPLOYMENT.md](./DEPLOYMENT.md)
3. **Deploy**: Push Docker image to ECR and create ECS service
4. **Setup CloudFront**: Create distribution pointing to ALB
5. **Monitor**: Setup CloudWatch alarms and logs

---

Built with ❤️ for production-grade Laravel deployments on AWS.
