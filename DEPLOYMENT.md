# CloudFront + ALB + ECS Deployment Guide

This Laravel application is production-ready for deployment on AWS with CloudFront CDN, Application Load Balancer (ALB), and Elastic Container Service (ECS).

## Architecture Overview

```
CloudFront CDN
    ↓
Application Load Balancer (ALB)
    ↓
ECS Cluster (EC2 Instances)
    ↓
RDS Database + ElastiCache
```

## Prerequisites

- AWS Account with appropriate permissions
- Docker installed locally
- AWS CLI configured
- ECR (Elastic Container Registry) repository created

## Local Development

### Build and Run Locally with Docker Compose

```bash
# Clone the repository
git clone <repository-url>
cd cloudfront-demo

# Copy environment file
cp .env.example .env

# Generate application key
docker-compose run app php artisan key:generate

# Build and start containers
docker-compose up -d

# Run migrations
docker-compose exec app php artisan migrate

# Access the application
# http://localhost
```

### Health Check

```bash
# Test health endpoint
curl http://localhost/health
```

## AWS ECS Deployment

### Step 1: Build and Push Docker Image to ECR

```bash
# Set your AWS region and account ID
AWS_REGION="us-east-1"
AWS_ACCOUNT_ID="123456789012"
ECR_REPOSITORY="cloudfront-demo"

# Login to ECR
aws ecr get-login-password --region $AWS_REGION | docker login --username AWS --password-stdin $AWS_ACCOUNT_ID.dkr.ecr.$AWS_REGION.amazonaws.com

# Build Docker image
docker build -t $ECR_REPOSITORY:latest .

# Tag image for ECR
docker tag $ECR_REPOSITORY:latest $AWS_ACCOUNT_ID.dkr.ecr.$AWS_REGION.amazonaws.com/$ECR_REPOSITORY:latest

# Push to ECR
docker push $AWS_ACCOUNT_ID.dkr.ecr.$AWS_REGION.amazonaws.com/$ECR_REPOSITORY:latest
```

### Step 2: Create ECS Cluster

```bash
# Create ECS cluster
aws ecs create-cluster --cluster-name cloudfront-demo-cluster --region $AWS_REGION
```

### Step 3: Create RDS Database

```bash
# Create RDS instance
aws rds create-db-instance \
  --db-instance-identifier cloudfront-demo-db \
  --db-instance-class db.t3.micro \
  --engine mysql \
  --master-username admin \
  --master-user-password YourSecurePassword123! \
  --allocated-storage 20 \
  --port 3306 \
  --region $AWS_REGION
```

### Step 4: Create ElastiCache Redis Cluster

```bash
# Create Redis cluster
aws elasticache create-cache-cluster \
  --cache-cluster-id cloudfront-demo-redis \
  --cache-node-type cache.t3.micro \
  --engine redis \
  --num-cache-nodes 1 \
  --region $AWS_REGION
```

### Step 5: Create ECS Task Definition

Create a file named `ecs-task-definition.json`:

```json
{
  "family": "cloudfront-demo",
  "networkMode": "bridge",
  "containerDefinitions": [
    {
      "name": "cloudfront-demo",
      "image": "ACCOUNT_ID.dkr.ecr.REGION.amazonaws.com/cloudfront-demo:latest",
      "memory": 512,
      "cpu": 256,
      "essential": true,
      "portMappings": [
        {
          "containerPort": 80,
          "hostPort": 0,
          "protocol": "tcp"
        }
      ],
      "environment": [
        {
          "name": "APP_ENV",
          "value": "production"
        },
        {
          "name": "APP_DEBUG",
          "value": "false"
        },
        {
          "name": "APP_URL",
          "value": "https://your-domain.com"
        }
      ],
      "logConfiguration": {
        "logDriver": "awslogs",
        "options": {
          "awslogs-group": "/ecs/cloudfront-demo",
          "awslogs-region": "REGION",
          "awslogs-stream-prefix": "ecs"
        }
      },
      "healthCheck": {
        "command": [
          "CMD-SHELL",
          "curl -f http://localhost/health || exit 1"
        ],
        "interval": 30,
        "timeout": 5,
        "retries": 3,
        "startPeriod": 60
      }
    }
  ]
}
```

Register the task definition:

```bash
aws ecs register-task-definition \
  --cli-input-json file://ecs-task-definition.json \
  --region $AWS_REGION
```

### Step 6: Create Application Load Balancer

```bash
# Create ALB
aws elbv2 create-load-balancer \
  --name cloudfront-demo-alb \
  --subnets subnet-xxxxx subnet-yyyyy \
  --security-groups sg-xxxxx \
  --scheme internet-facing \
  --type application \
  --region $AWS_REGION

# Create target group
aws elbv2 create-target-group \
  --name cloudfront-demo-tg \
  --protocol HTTP \
  --port 80 \
  --vpc-id vpc-xxxxx \
  --health-check-path /health \
  --health-check-protocol HTTP \
  --region $AWS_REGION

# Create listener
aws elbv2 create-listener \
  --load-balancer-arn arn:aws:elasticloadbalancing:... \
  --protocol HTTP \
  --port 80 \
  --default-actions Type=forward,TargetGroupArn=arn:aws:elasticloadbalancing:... \
  --region $AWS_REGION
```

### Step 7: Create ECS Service

```bash
aws ecs create-service \
  --cluster cloudfront-demo-cluster \
  --service-name cloudfront-demo-service \
  --task-definition cloudfront-demo:1 \
  --desired-count 2 \
  --launch-type EC2 \
  --load-balancers targetGroupArn=arn:aws:elasticloadbalancing:...,containerName=cloudfront-demo,containerPort=80 \
  --region $AWS_REGION
```

## CloudFront CDN Configuration

### Step 1: Create CloudFront Distribution

1. Go to AWS CloudFront Console
2. Create a new distribution with:
   - **Origin**: Your ALB DNS name
   - **Origin Protocol Policy**: HTTPS Only (recommended)
   - **Allowed HTTP Methods**: GET, HEAD, OPTIONS, PUT, POST, PATCH, DELETE
   - **Cache Policy**: Managed-CachingOptimized (or custom)
   - **Origin Request Policy**: AllViewer
   - **Compress Objects Automatically**: Yes

### Step 2: Configure Cache Behaviors

**For Static Assets (CSS, JS, Images):**
- Path Pattern: `*.js`, `*.css`, `*.jpg`, `*.png`, `*.gif`, `*.svg`, `*.woff*`
- TTL: 31536000 seconds (1 year)
- Compress: Yes

**For API Routes:**
- Path Pattern: `/api/*`
- TTL: 0 (no caching)
- Cache Policy: Managed-Elemental-APIGateway (or Disabled)

**For Default (HTML):**
- TTL: 3600 seconds (1 hour)
- Compress: Yes

### Step 3: Update Application URL

In your `.env` file on ECS:

```env
APP_URL=https://your-cloudfront-domain.cloudfront.net
CLOUDFRONT_URL=https://your-cloudfront-domain.cloudfront.net
```

## Important Configuration Points

### HTTPS & SSL

- **CloudFront to ALB**: Use HTTPS with certificate validation
- **ALB to Origin**: Configure security group to allow CloudFront IPs
- **Application**: HTTPS is forced in production via `AppServiceProvider.php`

### CloudFront Headers

The Apache configuration handles CloudFront headers:

```apache
SetEnvIf X-Forwarded-For "^(.*)$" CLIENT_IP=$1
SetEnvIf X-Forwarded-Proto "^(.*)$" FORWARDED_PROTO=$1
SetEnvIf CloudFront-Viewer-Country "^(.*)$" CLOUDFRONT_VIEWER_COUNTRY=$1
```

### Health Checks

- **ALB Health Check Path**: `/health`
- **Check Interval**: 30 seconds
- **Healthy Threshold**: 2 consecutive checks
- **Unhealthy Threshold**: 3 consecutive checks

## Monitoring & Logging

### CloudWatch Logs

```bash
# View application logs
aws logs tail /ecs/cloudfront-demo --follow
```

### CloudFront Monitoring

- Access CloudFront console to view cache hit ratio, bandwidth, and request metrics
- Set up CloudWatch alarms for errors and latency

## Database Migrations

Run migrations in ECS:

```bash
# Connect to ECS task
aws ecs execute-command \
  --cluster cloudfront-demo-cluster \
  --task <task-id> \
  --container cloudfront-demo \
  --interactive \
  --command "/bin/bash"

# Inside the container
php artisan migrate --force
php artisan cache:clear
php artisan config:cache
```

## Security Best Practices

1. **Secrets Management**: Use AWS Secrets Manager for sensitive data
2. **Network Security**: Restrict ALB security group to CloudFront IPs only
3. **Database Security**: Use RDS encryption and VPC security groups
4. **CORS**: Configure properly for CloudFront
5. **Rate Limiting**: Implemented in the application layer

## Troubleshooting

### Health Check Failures

```bash
# Check ECS task logs
aws logs tail /ecs/cloudfront-demo --follow

# Test health endpoint directly
curl https://your-alb-dns/health
```

### Cache Issues

1. Clear CloudFront cache:
```bash
aws cloudfront create-invalidation \
  --distribution-id <distribution-id> \
  --paths "/*"
```

2. Clear application cache:
```bash
php artisan cache:clear
php artisan config:cache
```

### Database Connection Issues

```bash
# Verify RDS connectivity from ECS
aws ecs execute-command ... --command "mysql -h <rds-endpoint> -u admin -p"
```

## Performance Optimization

1. **Enable Gzip Compression**: ✓ Configured in Apache
2. **Browser Caching**: ✓ Configured for static assets
3. **CloudFront Edge Caching**: ✓ Configured
4. **Database Optimization**: Index frequently queried columns
5. **Redis Caching**: ✓ ElastiCache configured

## Cost Optimization

- Use Reserved Instances for ECS
- Enable CloudFront compression
- Set appropriate TTLs
- Use S3 for static assets (optional)
- Monitor data transfer costs

## Auto-Scaling Configuration

Create Auto Scaling for ECS:

```bash
aws application-autoscaling register-scalable-target \
  --service-namespace ecs \
  --resource-id service/cloudfront-demo-cluster/cloudfront-demo-service \
  --scalable-dimension ecs:service:DesiredCount \
  --min-capacity 2 \
  --max-capacity 10

aws application-autoscaling put-scaling-policy \
  --policy-name cloudfront-demo-scaling \
  --service-namespace ecs \
  --resource-id service/cloudfront-demo-cluster/cloudfront-demo-service \
  --scalable-dimension ecs:service:DesiredCount \
  --policy-type TargetTrackingScaling \
  --target-tracking-scaling-policy-configuration file://scaling-policy.json
```

## Support & Documentation

- [Laravel Documentation](https://laravel.com/docs)
- [AWS ECS Documentation](https://docs.aws.amazon.com/ecs/)
- [AWS CloudFront Documentation](https://docs.aws.amazon.com/cloudfront/)
- [AWS ALB Documentation](https://docs.aws.amazon.com/elasticloadbalancing/latest/application/)
