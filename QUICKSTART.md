# 🚀 CloudFront + ALB + ECS Laravel Demo - Quick Start Guide

This Laravel application is fully configured for production deployment on AWS with CloudFront, ALB, and ECS.

## ✨ What's Included

✅ **Dockerfile** - Complete Docker setup with PHP 8.3, Apache, and all dependencies  
✅ **Production Apache Config** - CloudFront integration, security headers, compression  
✅ **HTTPS Enforcement** - Automatic redirect to HTTPS in production  
✅ **Health Check Endpoint** - `/health` for ALB monitoring  
✅ **Docker Compose** - Local development setup with MySQL and Redis  
✅ **Modern Welcome Page** - Beautiful, responsive UI with feature highlights  
✅ **Production .env** - Complete AWS configuration template  
✅ **GitHub Actions CI/CD** - Automated testing and ECS deployment  
✅ **Comprehensive Documentation** - Deployment guides and troubleshooting  

## 🚦 Quick Start (5 minutes)

### 1. Start Local Development
```bash
# Clone and setup
git clone <repo>
cd cloudfront-demo

# Start containers
docker-compose up -d

# Setup database
docker-compose exec app php artisan key:generate
docker-compose exec app php artisan migrate
docker-compose exec app npm run build

# Visit http://localhost
```

### 2. Test Health Endpoint
```bash
curl http://localhost/health

# Expected response:
# {"status":"healthy","timestamp":"2026-02-26T...","environment":"local"}
```

### 3. Deploy to AWS (Quick Steps)
```bash
# 1. Build Docker image
docker build -t cloudfront-demo:latest .

# 2. Push to ECR
aws ecr get-login-password | docker login --username AWS --password-stdin <account>.dkr.ecr.<region>.amazonaws.com
docker tag cloudfront-demo:latest <account>.dkr.ecr.<region>.amazonaws.com/cloudfront-demo:latest
docker push <account>.dkr.ecr.<region>.amazonaws.com/cloudfront-demo:latest

# 3. For full deployment steps, see DEPLOYMENT.md
```

## 📂 Key Files

| File | Purpose |
|------|---------|
| **Dockerfile** | Docker image with PHP 8.3, Apache, all extensions |
| **docker-compose.yml** | Local dev: app, MySQL, Redis |
| **docker/apache/site.conf** | Apache VirtualHost with CloudFront headers |
| **docker/start.sh** | Container startup script with migrations |
| **DEPLOYMENT.md** | Complete AWS deployment guide |
| **PRODUCTION-SETUP.md** | Summary of all production configs |
| **README-SETUP.md** | Full documentation |
| **.github/workflows/deploy.yml** | CI/CD pipeline |
| **.env.example** | Production environment template |

## 🔐 Security Features Implemented

✅ HTTPS enforcement in production  
✅ Security headers (X-Content-Type-Options, X-Frame-Options, etc.)  
✅ Secure cookies (HTTPOnly, Secure, SameSite)  
✅ CloudFront header handling  
✅ Gzip compression  
✅ SQL injection prevention (Laravel ORM)  
✅ CSRF protection (Laravel default)  

## 📊 Architecture

```
┌─────────────────────────────────────────────────┐
│         CloudFront CDN (Edge Locations)         │
│  - Caches static assets (1 year TTL)            │
│  - Caches HTML (1 hour TTL)                     │
│  - No caching for API (/api/*)                  │
└─────────────────────────────────────────────────┘
                        ↓
┌─────────────────────────────────────────────────┐
│   Application Load Balancer (ALB)               │
│  - Distributes traffic to ECS tasks             │
│  - Health checks every 30 seconds               │
│  - SSL/TLS termination                          │
└─────────────────────────────────────────────────┘
                        ↓
┌─────────────────────────────────────────────────┐
│   ECS Cluster (EC2 Instances)                   │
│  - Docker containers running Laravel            │
│  - Auto-scales based on load                    │
│  - Runs database migrations automatically       │
└─────────────────────────────────────────────────┘
                        ↓
┌──────────────┐  ┌──────────────┐  ┌──────────────┐
│ RDS MySQL DB │  │ ElastiCache  │  │ S3 for Files │
│              │  │ (Redis)      │  │              │
└──────────────┘  └──────────────┘  └──────────────┘
```

## 📝 Environment Variables

Key environment variables (see `.env.example` for complete list):

```env
APP_ENV=production           # Set to production
APP_DEBUG=false              # Disable debug in production
APP_URL=https://your-domain.com

# RDS Database
DB_HOST=your-rds-endpoint.rds.amazonaws.com
DB_DATABASE=cloudfront_db
DB_USERNAME=admin
DB_PASSWORD=your-password

# ElastiCache Redis
REDIS_HOST=your-cache.cache.amazonaws.com
CACHE_STORE=redis

# AWS S3
AWS_BUCKET=your-bucket
AWS_REGION=us-east-1

# CloudFront
CLOUDFRONT_URL=https://dxxxxx.cloudfront.net
```

## 🧪 Testing

```bash
# Run locally
docker-compose exec app php artisan test

# View logs
docker-compose logs app

# Stop containers
docker-compose down
```

## 📚 Documentation Files

1. **DEPLOYMENT.md** (100+ lines)
   - Complete AWS setup guide
   - ECS, RDS, ElastiCache, ALB, CloudFront
   - Step-by-step instructions
   - Troubleshooting guide

2. **PRODUCTION-SETUP.md**
   - Summary of all production configs
   - File descriptions
   - Features implemented
   - Security checklist

3. **README-SETUP.md**
   - Complete project documentation
   - Local development guide
   - Performance optimization
   - Monitoring setup

4. **.github/workflows/deploy.yml**
   - CI/CD pipeline
   - Build, test, and deploy steps
   - ECR push and ECS update

## 🎯 Deployment Checklist

Before deploying to production:

- [ ] Update `APP_NAME` in `.env`
- [ ] Set `APP_ENV=production`
- [ ] Set `APP_DEBUG=false`
- [ ] Generate new `APP_KEY`
- [ ] Configure database (`DB_*`)
- [ ] Configure Redis (`REDIS_*`)
- [ ] Configure AWS credentials
- [ ] Review DEPLOYMENT.md
- [ ] Test locally with docker-compose
- [ ] Create ECR repository
- [ ] Build and push Docker image
- [ ] Create ECS cluster and service
- [ ] Setup ALB with health checks
- [ ] Create CloudFront distribution
- [ ] Test health endpoint
- [ ] Setup CloudWatch monitoring

## 🆘 Quick Troubleshooting

### Health Check Failing?
```bash
# Check logs
docker-compose logs app

# Test directly
curl http://localhost/health
```

### Database Issues?
```bash
# Check connection
docker-compose exec app php artisan tinker
# Then: DB::connection()->getPdo();
```

### Cache Issues?
```bash
# Clear all caches
docker-compose exec app php artisan cache:clear
docker-compose exec app php artisan config:cache
```

## 📊 Performance Features

- **CloudFront Caching**: Global edge locations for fast content delivery
- **Gzip Compression**: Enabled in Apache for all text files
- **Browser Caching**: 1-year TTL for static assets
- **Redis Caching**: Session and query result caching
- **HTTP/2**: Supported through Apache
- **ETag Support**: For efficient cache validation

## 🔄 CI/CD Pipeline

Automated deployment with GitHub Actions:
1. Push to main/develop → Tests run
2. All tests pass → Build Docker image
3. Push to ECR → Deploy to ECS
4. Run migrations → Update CloudFront cache

## 📧 Support Resources

- **Laravel Docs**: https://laravel.com/docs
- **AWS ECS**: https://docs.aws.amazon.com/ecs/
- **AWS CloudFront**: https://docs.aws.amazon.com/cloudfront/
- **Docker**: https://docs.docker.com/

---

## 🎓 Learning Path

1. **Start Here**: Run `docker-compose up -d`
2. **Explore**: Check the welcome page at `http://localhost`
3. **Test**: Call `/health` endpoint
4. **Deploy**: Follow DEPLOYMENT.md for AWS setup
5. **Monitor**: Setup CloudWatch alarms
6. **Optimize**: Use CloudFront metrics to tune caching

## 🌟 Next Steps

1. **Customize**: Update the welcome page and add your routes
2. **Configure AWS**: Follow DEPLOYMENT.md step-by-step
3. **Setup CI/CD**: Add AWS credentials to GitHub Secrets
4. **Monitor**: Setup CloudWatch alarms and dashboards
5. **Scale**: Configure auto-scaling policies for ECS

---

**Status**: ✅ Production Ready  
**Version**: 1.0.0  
**Last Updated**: February 2026

For detailed guides, see DEPLOYMENT.md and PRODUCTION-SETUP.md
