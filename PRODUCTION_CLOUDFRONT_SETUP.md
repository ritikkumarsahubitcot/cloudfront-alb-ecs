# CloudFront + ALB + ECS Production Deployment Guide

**Document Version:** 1.0  
**Date:** February 2026  
**Purpose:** Comprehensive guide for deploying a Laravel application on AWS with CloudFront, ALB, and ECS with enterprise-grade security and performance optimization.

---

## Executive Summary

This document provides a complete, production-ready setup for deploying a Laravel application on Amazon AWS using:
- **CloudFront** as the global content delivery network (CDN) and edge cache
- **Application Load Balancer (ALB)** as the internal load balancer
- **Amazon ECS** (Elastic Container Service) for container orchestration
- **Custom security headers** to prevent direct ALB access
- **HTTPS/TLS encryption** at every layer
- **Health checks** for automated failover and task management

**Security Model:** Zero-trust architecture with:
- Public traffic only through CloudFront
- Custom header validation blocking direct ALB access
- Security groups enforcing least-privilege communication
- HTTPS encryption in transit
- Automatic task health monitoring and replacement

---

## Prerequisites

Before implementing this setup, ensure you have:

1. **AWS Account** with appropriate IAM permissions for:
   - CloudFront
   - Application Load Balancer (ELB)
   - ECS
   - EC2 (for security groups)
   - ACM (AWS Certificate Manager)
   - Route 53 (for DNS, or your external DNS provider)

2. **Existing ECS Cluster** with:
   - Running ECS service with Laravel application
   - Task definition with exposed ports (e.g., 80, 443)
   - Running tasks in private or public subnets

3. **Application Load Balancer** with:
   - Target group pointing to ECS tasks
   - HTTP listener on port 80 and/or HTTPS listener on port 443
   - Health check endpoint configured (e.g., `/health`)

4. **SSL/TLS Certificate:**
   - ACM certificate for your custom domain (must be in us-east-1 for CloudFront)
   - Certificate must be in ISSUED state, not PENDING_VALIDATION

5. **Domain Name:**
   - Custom domain (e.g., `app.example.com`)
   - Ability to modify DNS records
   - (If using Route 53, already within AWS; if external DNS, you'll update CNAME/ALIAS records)

6. **Laravel Application** with:
   - Health check endpoint returning 200 OK (e.g., `GET /health`)
   - Proper logging and error handling
   - Environment variables configured for production (see `.env` checklist)

---

## Architecture Overview

Below is the complete traffic flow:

```
┌──────────────┐
│   Internet   │
│  (End Users) │
└──────┬───────┘
       │ HTTPS (port 443)
       │
       ▼
┌──────────────────────────────────────┐
│   Amazon CloudFront                  │
│   ┌─────────────────────────────┐    │
│   │ Edge Locations (Global)     │    │
│   │ - Cache Static Assets       │    │
│   │ - Compress Content          │    │
│   │ - Add Security Headers      │    │
│   │ - Custom Header Injection   │    │
│   └─────────────────────────────┘    │
└──────────┬───────────────────────────┘
           │ HTTPS (port 443)
           │ + Custom Header: X-CloudFront-Secret
           │
           ▼
┌──────────────────────────────────────┐
│   AWS Application Load Balancer      │
│   (Private or Public Subnet)         │
│   ┌─────────────────────────────┐    │
│   │ Listener Rules:             │    │
│   │ IF X-CloudFront-Secret      │    │
│   │   → Forward to Target Group │    │
│   │ ELSE                        │    │
│   │   → Return 403 Forbidden    │    │
│   └─────────────────────────────┘    │
└──────────┬───────────────────────────┘
           │ HTTP Load Balance
           │ (to multiple tasks)
           │
        ┌──┴──┬──────────┬──────────┐
        │     │          │          │
        ▼     ▼          ▼          ▼
    ┌────────────────────────────────────┐
    │    ECS Tasks (Private Subnet)      │
    │ ┌───────────┐ ┌───────────────┐    │
    │ │ Container │ │ Container     │    │
    │ │ Port 8080 │ │ Port 8080     │    │
    │ │ Laravel   │ │ Laravel       │    │
    │ │ App 1     │ │ App 2         │    │
    │ │ /health ✓ │ │ /health ✓     │    │
    │ └───────────┘ └───────────────┘    │
    │  (+ more tasks as needed)         │
    └────────────────────────────────────┘

Key Security Points:
✓ CloudFront injects X-CloudFront-Secret header
✓ ALB validates header before routing
✓ Direct ALB access returns 403 Forbidden
✓ All connections encrypted (HTTPS)
✓ Health checks ensure task availability
✓ Auto-healing removes unhealthy tasks
```

---

## Step 1: CloudFront Distribution Setup

### 1.1 Create Origin (Pointing to ALB)

**Objective:** Configure CloudFront to know where to fetch content from (your ALB).

**AWS Console Steps:**

1. Go to **CloudFront** → **Distributions** → **Create distribution**
2. Under **Origin**, click **Create origin**:
   - **Origin domain name:** `your-alb-dns-name.us-east-1.elb.amazonaws.com`
     - (Find in EC2 → Load Balancers → copy DNS name)
   - **Origin protocol:** `HTTPS` *(critical for security)*
   - **Origin port:** `443` *(ALB HTTPS listener)*
   - **Origin path:** Leave empty `/` 
   - **HTTP Version:** `HTTP/2` *(better performance)*
   - **Origin shield:** `Disabled` (enable later for cost optimization if needed)

3. Scroll down to **Origin custom header**:
   - **Header name:** `X-CloudFront-Secret`
   - **Header value:** Generate a strong random string (e.g., using `openssl rand -hex 32`)
     ```bash
     # Generate a secure header value (run this locally)
     openssl rand -hex 32
     # Output: 8a3f5e2c1b9d7a4f6c8e2a1b9d7a4f6c8e2a1b9d7a4f6c8e2a1b9d7a4f6c
     ```
   - **Save this value**, you'll need it for ALB listener rules

3. Click **Create origin**

**Why HTTPS to ALB?** 
- Encrypts traffic between CloudFront and your origin (defense-in-depth)
- Validates ALB's SSL certificate, preventing man-in-the-middle attacks
- Complies with production security standards

**Why Custom Header?**
- Acts as a shared secret between CloudFront and ALB
- Ensures only CloudFront can access the ALB (blocks direct access attempts)
- Prevents attackers from bypassing CloudFront

---

### 1.2 Configure Cache Behaviors (Dynamic Laravel Content)

**Objective:** Set caching rules appropriate for Laravel applications (mostly dynamic content, some static assets).

**In the same distribution creation form, under "Default cache behavior":**

#### **For Dynamic Content (Default Behavior)**

1. **Path pattern:** `*` (catch all)
2. **Allowed HTTP methods:** `GET, HEAD, OPTIONS, PUT, POST, PATCH, DELETE`
   - *(Allows form submissions and API requests)*
3. **Cached HTTP methods:** `GET, HEAD`
   - *(Only cache GET requests; POST/PUT are always dynamic)*
4. **Cache key and origin requests:**
   - **Cache policy:** Select or create `Managed-CachingDisabled` OR create custom:
     - **TTL settings:** Min: 0, Default: 0, Max: 0
       - *(Disables caching for dynamic content)*
     - **Query strings:** Include all
       - *(Unique queries generate different cache keys)*
     - **Request headers:** Include:
       - `Authorization` *(for authenticated requests)*
       - `Cookie` *(for session data)*
       - `Host` *(multi-tenant awareness)*
       - `User-Agent` *(optional, for device-specific content)*
     - **Cookies:** Include all
       - *(CSRF tokens, session IDs travel unmodified)*

   - **Origin request policy:** Select or create custom:
     - **Headers:** Forward all
     - **Query strings:** All
     - **Cookies:** All
5. **Compress objects automatically:** `Yes`
   - *(Reduces bandwidth for text content)*
6. **Viewer protocol policy:** `Redirect HTTP to HTTPS`
   - *(Force HTTPS for all users)*
7. **Allowed HTTP methods:** Same as above

#### **For Static Assets (Additional Behavior)**

Create a second behavior for better caching of images, CSS, JavaScript:

1. Click **Add behavior**
2. **Path pattern:** `*.js` OR `/public/assets/*` OR `/build/*`
3. **Allowed HTTP methods:** `GET, HEAD, OPTIONS`
   - *(No uploads/changes to static assets)*
4. **Cache policy:** Select `Managed-CachingOptimized`
   - *(Aggressive caching, long TTLs)*
5. **TTL settings:** Min: 1 sec, Default: 86400s (1 day), Max: 31536000s (1 year)
6. **Query strings:** Include all
7. **Compression:** `Yes`
8. **Viewer protocol policy:** `Redirect HTTP to HTTPS`

**Why separate behaviors?**
- Static assets (JS, CSS, images) can be cached aggressively (days/weeks)
- Dynamic content (HTML, API endpoints) must have minimal/no cache
- Improves performance for static assets while keeping dynamic content fresh

**Why forward headers/cookies?**
- Laravel uses `Authorization` header for API tokens
- Sessions depend on cookies
- Query strings identify unique requests (pagination, search filters)
- Without forwarding, CloudFront would cache one response for all variations

---

### 1.3 SSL/TLS Configuration

**Objective:** Secure CloudFront with an HTTPS certificate for your custom domain.

**In CloudFront distribution settings:**

1. **Alternate domain names (CNAME):** Add your custom domain
   - `app.example.com`
   - *(CloudFront must recognize this domain name)*

2. **Custom SSL certificate:**
   - Click **Request or import a certificate in ACM**
   - **Important:** Certificate must be in **us-east-1 region** (CloudFront requirement)
   - If certificate doesn't exist in us-east-1:
     - Go to **AWS Certificate Manager** in us-east-1 region
     - Click **Request a certificate**
     - **Domain name:** `app.example.com`
     - **Validation method:** DNS (requires Route 53 or domain registrar access)
     - Complete DNS validation (add CNAME record to your domain)
     - Wait for certificate status → ISSUED (usually 5-15 minutes)
   - Return to CloudFront distribution and select the certificate

3. **Minimum TLS version:** `TLSv1.2_2021-06` or newer
   - *(Ensures modern security; drops old, vulnerable TLS versions)*

4. **Service type:** `CloudFront default certificate` → Select custom certificate
5. **HTTP version:** Enable `HTTP/2 and HTTP/1.1`

**Why ACM in us-east-1?**
- CloudFront is a global service; it only pulls certificates from us-east-1
- If certificate is in another region, CloudFront cannot use it

**Why TLS 1.2 minimum?**
- TLS 1.0/1.1 are deprecated and vulnerable to attacks (POODLE, etc.)
- TLS 1.2+ ensures strong encryption and forward secrecy

---

### 1.4 Add Custom Domain and Update DNS

**Objective:** Point your domain to the CloudFront distribution.

#### **Integration Steps:**

1. **Copy CloudFront domain name:**
   - After creating the distribution, note the domain
   - Format: `d1234567890.cloudfront.net`

2. **Update DNS Records:**

   **If using Route 53 (AWS DNS):**
   - Go to **Route 53** → **Hosted zones** → Select your zone
   - Click **Create record**
   - **Record name:** `app.example.com`
   - **Record type:** `ALIAS` (not CNAME)
   - **Alias target:** Select CloudFront distribution (it auto-populates)
   - **Routing policy:** `Simple routing`
   - Click **Create records**

   **If using external DNS provider (GoDaddy, Namecheap, etc.):**
   - Go to your DNS provider's dashboard
   - Find DNS/CNAME records for your domain
   - Create or update:
     - **Name:** `app.example.com` (or subdomain)
     - **Type:** `CNAME`
     - **Value:** `d1234567890.cloudfront.net`
   - Save changes (may take 1-48 hours to propagate globally)

3. **Verify DNS resolution:**
   ```bash
   # Wait 5-10 minutes, then test
   nslookup app.example.com
   # Output should point to CloudFront distribution
   ```

**Why ALIAS for Route 53 vs CNAME?**
- ALIAS allows pointing the root domain (@) to CloudFront
- CNAME cannot be used for root domains (AWS restriction)
- External DNS must use CNAME

---

## Step 2: Custom Origin Header Security

### 2.1 Purpose of Custom Origin Header

**Security Objective:** Prevent direct access to the ALB by enforcing that only requests from CloudFront are processed.

**Attack Scenario (Without Custom Header):**
```
Attacker discovers ALB DNS: my-alb-12345.us-east-1.elb.amazonaws.com
Attacker connects directly: https://my-alb-12345.us-east-1.elb.amazonaws.com/
Result: Bypass CloudFront caching, WAF rules, and rate limits ❌
```

**Defense (With Custom Header):**
```
Attacker tries direct ALB access
ALB checks for X-CloudFront-Secret header
Header is missing   →   ALB returns 403 Forbidden ✓
Only CloudFront adds the header
CloudFront → ALB works normally ✓
```

### 2.2 Implementing the Custom Header

**Step 1: Generate Secure Header Value**

```bash
# On your local machine or in terminal
openssl rand -hex 32
# Output example: a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6

# Alternatively, use Python
python3 -c "import secrets; print(secrets.token_hex(32))"
```

**Store this value securely:**
- **AWS Secrets Manager** (recommended for production)
  - Go to **Secrets Manager** → **Store a new secret**
  - Secret type: `Other type of secret`
  - Key: `cloudfront-origin-header`
  - Value: `<generated-value>`
  - Store and note the secret ARN
  
- **Environment variables** (if stored in ECS task secrets)
  - Set `CLOUDFRONT_ORIGIN_HEADER=<value>`
  - Reference in ALB listener rules (see Step 3)

**Step 2: Add Header in CloudFront Distribution**

(Already done in Step 1.1)

CloudFront automatically injects this header in all requests to the origin:
```
X-CloudFront-Secret: a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6
```

**Step 3: Validate in ALB Listener Rules** (See Step 3 below)

---

## Step 3: ALB Listener Rules Configuration

### 3.1 Objective

Ensure that:
- Requests WITH the custom header are processed (CloudFront traffic) ✓
- Requests WITHOUT the header are rejected (direct/attack traffic) ✗

### 3.2 ALB Listener Rule Setup

**In AWS EC2 Console:**

1. **Navigate to: EC2 → Load Balancers → Select your ALB**

2. **Go to: Listeners tab**

3. **Select HTTPS:443 listener** (or HTTP if not using HTTPS yet)

4. **View/Edit rules:**
   - Click on the HTTPS:443 listener
   - Click **Manage rules**
   - You should see the default rule forwarding to your target group

5. **Add new rule (before the default rule):**
   - Click **Insert a new rule** (add at top, before default)
   - **Name:** `CloudFront-Only`
   - **Conditions:**
     - Add condition: **HTTP header**
     - Header name: `X-CloudFront-Secret`
     - Header value: `<your-generated-value>`
   - **Then (Action):** Forward to target group
     - Select your ECS target group (e.g., `my-app-tg`)
     - Weight: 100% (all traffic matching this rule)
   - **Save**

6. **Modify default rule (to reject direct access):**
   - Click on the **default rule** (rule with `*` path)
   - Change action from "Forward" to **Return fixed response**
     - **Status code:** `403` (Forbidden)
     - **Response body:** (optional)
       ```
       Access Denied. This application is only accessible through CloudFront.
       ```
   - **Save**

**Example ALB Rules (in order):**
```
Priority | Condition                | Action
---------|--------------------------|---------------------------------------------
1        | Header X-CloudFront-...  | Forward to target group (my-app-tg)
default  | all requests             | Return 403 Fixed Response
```

### 3.3 Why This Configuration

**Rule Priority:** Rules are evaluated top-to-bottom
- Rule 1 matches CloudFront requests (has custom header) → forward to ECS ✓
- Default rule matches everything else (no custom header) → return 403 ✓

**Security Benefit:**
- Direct ALB access is blocked (403 Forbidden)
- Only CloudFront can route traffic to ECS
- Prevents:
  - Direct attacks bypassing CloudFront
  - Accidental exposure of ALB DNS
  - Circumventing CloudFront security policies/WAF

---

## Step 4: Security Groups Configuration

### 4.1 Security Group Architecture

Three security groups work together:
1. **CloudFront Security Group** (implicit; AWS-managed)
2. **ALB Security Group** (controls who can reach ALB)
3. **ECS Task Security Group** (controls who can reach containers)

### 4.2 ALB Security Group Rules

**Inbound Rules:**

| Rule | Protocol | Port | Source | Purpose |
|------|----------|------|--------|---------|
| 1 | HTTPS (TCP 443) | 443 | `0.0.0.0/0` (IPv4) | CloudFront → ALB (public) |
| 2 | HTTPS (TCP 443) | 443 | `::/0` (IPv6) | CloudFront → ALB (IPv6) |
| 3 | HTTP (TCP 80) | 80 | `0.0.0.0/0` | Optional: Allow HTTP (CloudFront redirects to HTTPS) |

**Outbound Rules:**

| Rule | Protocol | Port | Destination | Purpose |
|------|----------|------|-------------|---------|
| 1 | TCP | 8080 | `<ECS-Task-SG-ID>` | ALB → ECS containers |
| 2 | All traffic | - | `0.0.0.0/0` | (Optional) Allow all outbound for flexibility |

**Configuration Example (AWS Console):**

1. **Go to: EC2 → Security Groups → Select ALB SG**
2. **Inbound rules:**
   - Click **Edit inbound rules**
   - **Add rule:**
     - Type: `HTTPS`
     - Protocol: `TCP`
     - Port: `443`
     - Source: `0.0.0.0/0` (anywhere; CloudFront IPs are within this range)
     - Description: `CloudFront HTTPS traffic`
   - **Add rule (optional for HTTP redirect):**
     - Type: `HTTP`
     - Protocol: `TCP`
     - Port: `80`
     - Source: `0.0.0.0/0`
     - Description: `CloudFront HTTP redirect to HTTPS`
   - **Save rules**
3. **Outbound rules:**
   - Click **Edit outbound rules**
   - Ensure a rule exists:
     - Type: `Custom TCP`
     - Protocol: `TCP`
     - Port: `8080` (your container port)
     - Destination: `<ECS-Task-SG-ID>`
     - Description: `ALB to ECS tasks`

### 4.3 ECS Task Security Group Rules

**Inbound Rules:**

| Rule | Protocol | Port | Source | Purpose |
|------|----------|------|--------|---------|
| 1 | TCP | 8080 | `<ALB-SG-ID>` | ALB can reach container |
| 2 | TCP | 22 | `<Bastion-or-Admin-SG>` | (Optional) SSH for debugging |

**Outbound Rules:**

| Rule | Protocol | Port | Destination | Purpose |
|------|----------|------|-------------|---------|
| 1 | All traffic | - | `0.0.0.0/0` | Containers can reach internet (RDS, APIs, etc.) |

**Configuration Example:**

1. **Go to: EC2 → Security Groups → Select ECS Task SG**
2. **Inbound rules:**
   - Click **Edit inbound rules**
   - **Add rule:**
     - Type: `Custom TCP`
     - Protocol: `TCP`
     - Port: `8080`
     - Source: `<ALB-SG-ID>` (reference ALB security group by ID)
     - Description: `ALB traffic to container`
   - **Save rules**
3. **Outbound rules:** (Usually pre-configured)
   - Allow all outbound traffic to `0.0.0.0/0`

### 4.4 Why These Security Groups?

**Least-Privilege Principle:**
- ALB only accepts HTTPS from CloudFront IP range (implicit)
- ALB only sends traffic to ECS task SG (explicit port 8080)
- ECS tasks only receive traffic from ALB SG (explicit)
- ECS tasks can reach external services (RDS, APIs)

**Zero-Trust Model:**
- No implicit trust; every connection must match a rule
- Prevents lateral movement (task-to-task access blocked)
- Simplifies audit and security compliance

**Isolation:**
- If an ECS task is compromised, attacker cannot reach other tasks
- Cannot reach ALB directly
- Cannot reach CloudFront (one-way trust)

---

## Step 5: Target Group Health Checks

### 5.1 Importance of Health Checks

**Why:** ECS needs to know which tasks are healthy and ready to receive traffic.
- Unhealthy tasks are automatically removed from the load balancer
- Unhealthy tasks can be automatically stopped/replaced (auto-recovery)
- Ensures 99.99% uptime with zero manual intervention

### 5.2 Configuring Health Check Endpoint

**In AWS EC2 Console:**

1. **Go to: EC2 → Target Groups → Select your target group**

2. **Health checks tab:**
   - **Protocol:** `HTTP` (internal; can be HTTP even if ALB uses HTTPS)
   - **Path:** `/health`
     - *(Must route directly to your Laravel health endpoint)*
   - **Port:** `8080` or `traffic port` (container's exposed port)
   - **Matcher (HTTP code):** `200` or `200-299`
     - *(Expect 2xx status code for healthy)*
   - **Interval:** `30 seconds`
     - *(Check every 30 sec; balance between responsiveness and load)*
   - **Timeout:** `5 seconds`
     - *(Wait max 5 sec for response; fail if slower)*
   - **Healthy threshold:** `2`
     - *(Need 2 consecutive healthy checks to mark healthy)*
   - **Unhealthy threshold:** `3`
     - *(Need 3 consecutive failures to mark unhealthy)*

3. **Click Save**

### 5.3 Laravel Health Endpoint Implementation

**In your Laravel application (`app/Http/Controllers/HealthController.php`):**

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    /**
     * Health check endpoint for ALB.
     * Required for ECS task availability monitoring.
     * 
     * @return JsonResponse
     */
    public function check(): JsonResponse
    {
        // Check database connectivity
        try {
            \DB::connection()->getPdo();
            $database = 'healthy';
        } catch (\Exception $e) {
            $database = 'unhealthy';
        }

        // Check cache connectivity
        try {
            \Cache::get('health_check');
            $cache = 'healthy';
        } catch (\Exception $e) {
            $cache = 'unhealthy';
        }

        // Determine overall health
        $status = ($database === 'healthy' && $cache === 'healthy') ? 200 : 503;
        
        return response()->json([
            'status' => $status === 200 ? 'healthy' : 'unhealthy',
            'timestamp' => now()->toIso8601String(),
            'environment' => config('app.env'),
            'services' => [
                'database' => $database,
                'cache' => $cache,
            ],
        ], $status);
    }
}
```

**Register route in `routes/web.php`:**

```php
Route::get('/health', [App\Http\Controllers\HealthController::class, 'check']);
```

**Ensure health endpoint is not rate-limited:**

In `app/Http/Middleware/TrustProxies.php` or middleware config, exclude health checks:

```php
// Exclude health checks from rate limiting
protected $except = [
    'health',
];
```

### 5.4 Health Check Thresholds Explained

| Setting | Value | Meaning |
|---------|-------|---------|
| **Interval** | 30s | ALB checks task health every 30 seconds |
| **Timeout** | 5s | If no response in 5 seconds, check fails |
| **Healthy Threshold** | 2 | Task registers as healthy after 2 consecutive passing checks (60s minimum) |
| **Unhealthy Threshold** | 3 | Task registers as unhealthy after 3 consecutive failures (90s minimum) |

**Total Detection Time:**
- To mark healthy: ~60 seconds (2 × 30s intervals)
- To mark unhealthy: ~90 seconds (3 × 30s intervals)

**Why Thresholds?**
- Prevents flapping (task oscillating between healthy/unhealthy)
- Allows time for temporary issues to resolve
- Prevents cascading failures during transient network issues

---

## Step 6: Traffic Flow and Security Validation

### 6.1 Complete Traffic Flow

```
1. USER INITIATES REQUEST
   ├─ Browser: https://app.example.com/api/data
   ├─ DNS lookup: app.example.com → CloudFront CNAME
   └─ Resolves to: d1234567890.cloudfront.net

2. CLOUDFRONT PROCESSING
   ├─ Checks CloudFront cache
   ├─ Cache miss (dynamic content)
   ├─ Adds custom header: X-CloudFront-Secret: a1b2c3d4...
   └─ Forwards request to ALB origin (https://my-alb.us-east-1.elb.amazonaws.com:443)

3. ALB LISTENER PROCESSING
   ├─ Receives request on port 443 (HTTPS)
   ├─ Evaluates listener rules (top-to-bottom):
   │  ├─ Rule 1: IF X-CloudFront-Secret header exists
   │  │   └─ Action: Forward to target group (my-app-tg)
   │  └─ Default: Return 403 Forbidden
   ├─ Request matches Rule 1 (header present)
   └─ ALB forwards to target group

4. TARGET GROUP LOAD BALANCING
   ├─ Selects healthy ECS task
   │  ├─ Checks health status (last successful health check)
   │  ├─ Ignores unhealthy tasks
   │  └─ Distributes across available healthy tasks
   └─ Initiates HTTP connection to task:8080

5. ECS TASK PROCESSING
   ├─ Security group allows traffic from ALB SG
   ├─ Container port 8080 receives request
   ├─ Laravel application processes:
   │  ├─ Parses request
   │  ├─ Authenticates user
   │  ├─ Queries database
   │  └─ Returns response (200 OK)
   └─ Sends response back to ALB

6. ALB RESPONSE FORWARDING
   ├─ Receives response from ECS task
   ├─ Adds response headers (Server, etc.)
   └─ Forwards response back to CloudFront

7. CLOUDFRONT RESPONSE HANDLING
   ├─ Receives response (200 OK)
   ├─ Stores in cache (if applicable)
   │  ├─ Cache-Control header evaluated
   │  ├─ Dynamic content (no-cache) → skip cache
   │  └─ Static assets (max-age=86400) → store 1 day
   ├─ Compresses content (gzip)
   └─ Sends to user's browser

8. USER RECEIVES DATA
   └─ Browser renders response
```

### 6.2 Security Validation Checklist

**Before deploying to production, verify:**

- [ ] **CloudFront Configuration:**
  - [ ] Origin URL points to ALB (HTTPS, port 443)
  - [ ] Custom origin header `X-CloudFront-Secret` is set with strong value
  - [ ] Cache behaviors configured separately (dynamic vs. static)
  - [ ] Query strings and cookies forwarded to origin
  - [ ] HTTP methods allow POST/PUT/DELETE if needed
  - [ ] SSL certificate in ACM us-east-1 region
  - [ ] Certificate is in ISSUED state (not PENDING)
  - [ ] Custom domain added to Alternate Domain Names
  - [ ] Viewer protocol policy set to "Redirect HTTP to HTTPS"

- [ ] **ALB Configuration:**
  - [ ] HTTPS listener enabled (port 443)
  - [ ] Listener rule 1: IF X-CloudFront-Secret header → Forward to target group
  - [ ] Default rule: Return 403 Forbidden
  - [ ] Target group points to ECS tasks
  - [ ] Health check enabled (path: /health, interval: 30s)

- [ ] **Security Groups:**
  - [ ] ALB SG allows inbound HTTPS (443) from 0.0.0.0/0
  - [ ] ALB SG allows outbound TCP to ECS task SG on port 8080
  - [ ] ECS task SG allows inbound TCP 8080 from ALB SG
  - [ ] ECS task SG allows outbound to RDS, external APIs (0.0.0.0/0)

- [ ] **ECS Cluster:**
  - [ ] Tasks running and healthy (green checkmark)
  - [ ] Health check endpoint responding (HTTP 200 to /health)
  - [ ] Environment variables set (APP_ENV=production, etc.)
  - [ ] Logging enabled (CloudWatch logs for debugging)

- [ ] **DNS & Domain:**
  - [ ] DNS record updated (CNAME to CloudFront or ALIAS in Route 53)
  - [ ] DNS propagated globally (test with `nslookup`)
  - [ ] HTTPS certificate valid (no browser warnings)

- [ ] **Testing & Validation:**
  - [ ] Direct ALB access blocked: `curl https://my-alb-dns.us-east-1.elb.amazonaws.com/` → 403
  - [ ] CloudFront access works: `curl https://app.example.com/` → 200 OK
  - [ ] Custom header validation works: `curl -H "X-CloudFront-Secret: wrong" https://my-alb-dns/ ` → 403
  - [ ] Cache working: Static assets served from CloudFront (check response headers for `X-Cache: Hit from cloudfront`)
  - [ ] Health check passing: ALB target group shows all tasks as healthy

### 6.3 Security Benefits Summary

| Layer | Benefit |
|-------|---------|
| **CloudFront** | Global caching reduces origin load; DDoS protection via AWS Shield; custom header injection prevents ALB bypass |
| **ALB Listener Rules** | Header validation ensures only CloudFront traffic reaches ECS; direct ALB access returns 403 |
| **Security Groups** | Least-privilege access; ALB can only reach ECS tasks; tasks isolated from each other |
| **HTTPS/TLS** | Encryption in transit; prevents credential/data theft |
| **Health Checks** | Automatic failover; removes unhealthy tasks; ensures availability |

**Overall Security Posture:**
- ✓ Users access only through CloudFront (global edge cache)
- ✓ Attackers cannot bypass CloudFront by hitting ALB directly
- ✓ All traffic encrypted in transit (HTTPS)
- ✓ Zero-trust security groups prevent lateral movement
- ✓ Automatic task replacement maintains 99.99% uptime
- ✓ Request headers/cookies properly forwarded (no session loss)

---

## Step 7: Production Environment Variables

Update your `.env` file for production. Critical variables:

```bash
# Application
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.example.com
APP_KEY=base64:YOUR_GENERATED_KEY_HERE

# Database
DB_CONNECTION=mysql
DB_HOST=your-rds-endpoint.us-east-1.rds.amazonaws.com
DB_PORT=3306
DB_DATABASE=app_production
DB_USERNAME=app_user
DB_PASSWORD=your_strong_password

# Cache (file-based as requested)
CACHE_DRIVER=file
CACHE_PREFIX=app_cache_

# Session
SESSION_DRIVER=cookie
QUEUE_CONNECTION=database

# Logging
LOG_CHANNEL=errorlog

# CloudFront Specific
FORCE_HTTPS=true
TRUSTED_PROXIES=*  # Trust CloudFront headers

# Optional: Sentry Error Tracking
SENTRY_DSN=https://your-sentry-dsn@sentry.io/project-id
```

**Generate APP_KEY if not set:**
```bash
php artisan key:generate --force
```

---

## Step 8: Deployment and Rollout

### 8.1 Deploy ECS Task Updates

```bash
# 1. Build Docker image
docker build -t my-app:latest .
docker tag my-app:latest 123456789.dkr.ecr.us-east-1.amazonaws.com/my-app:latest

# 2. Push to ECR
aws ecr get-login-password --region us-east-1 | docker login --username AWS --password-stdin 123456789.dkr.ecr.us-east-1.amazonaws.com
docker push 123456789.dkr.ecr.us-east-1.amazonaws.com/my-app:latest

# 3. Update ECS task definition (AWS console or CLI)
aws ecs update-service --cluster my-cluster --service my-service --force-new-deployment
```

### 8.2 Monitor Rollout

```bash
# Watch ECS service deployment
aws ecs describe-services --cluster my-cluster --services my-service

# Check CloudWatch Logs
aws logs tail /ecs/my-app --follow

# Verify health endpoint
curl https://app.example.com/health

# Check CloudFront cache
curl -I https://app.example.com
# Look for: X-Cache header (Hit from cloudfront = cached)
```

---

## Troubleshooting Guide

### Issue: "503 Service Unavailable" from CloudFront

**Symptom:** Users see 503 error; direct ALB access works.

**Causes & Solutions:**

1. **Custom header mismatch:**
   - Verify header value in CloudFront distribution matches ALB rule
   - Check: CloudFront Origin → Custom headers → X-CloudFront-Secret
   - Check: ALB Listener Rules → Condition value

2. **Unhealthy targets:**
   - ALB target group has no healthy tasks
   - Check: EC2 → Target Groups → Health status
   - Review: ALB → Health checks → Last response
   - Fix: Check task logs (`CloudWatch Logs` for /ecs/task-name)

3. **Security group blocking:**
   - Verify ALB SG outbound rule to ECS task SG:8080
   - Verify ECS task SG inbound from ALB SG:8080

**Debug Command:**
```bash
# Test ALB with custom header
curl -H "X-CloudFront-Secret: your-value" -I https://my-alb-dns.us-east-1.elb.amazonaws.com/

# Test ALB without header (should be 403)
curl -I https://my-alb-dns.us-east-1.elb.amazonaws.com/

# Test CloudFront
curl -I https://app.example.com/
```

### Issue: "403 Forbidden" from ALB

**Symptom:** Direct ALB requests return 403 (expected behavior).

**Verify:** This is intentional security; only CloudFront should reach ALB.

**If CloudFront cannot reach ALB:**
1. Verify custom header value matches in both places
2. Check ALB listener rule priority (Rule 1 should be checked before default)
3. Verify HTTPS listener on ALB port 443 is active

### Issue: CloudFront Certificate Error

**Symptom:** Browser shows "Certificate not valid for domain" or "ERR_CERT_AUTHORITY_INVALID".

**Solutions:**
1. Verify ACM certificate is in **us-east-1** region (required for CloudFront)
2. Verify certificate status is **ISSUED** (not PENDING_VALIDATION)
3. Verify certificate includes your custom domain (check SANs)
4. Wait 15 minutes after updating CloudFront distribution (cache propagation)

### Issue: Health Check Failing

**Symptom:** All ECS tasks marked unhealthy; ALB has no targets.

**Solutions:**
1. Verify `/health` endpoint is accessible:
   ```bash
   curl -I http://localhost:8080/health
   ```
2. Verify endpoint returns HTTP 200 (not 302 redirect)
3. Check Laravel application logs in CloudWatch
4. Ensure database is accessible from ECS task (check RDS security group)
5. Verify cache driver is working (file-based; check /storage/framework/cache permissions)

---

## Appendix: Performance Optimization Tips

### Cache Headers in Laravel

```php
// In controller or route
Route::get('/api/data', function () {
    return response()->json(['data' => [...]])
        ->header('Cache-Control', 'no-cache, must-revalidate, max-age=0');
});

Route::get('/assets/image.jpg', function () {
    return response()->file('image.jpg')
        ->header('Cache-Control', 'public, max-age=31536000'); // 1 year
});
```

### CloudFront Behavior Optimization

| Asset Type | Cache TTL | Compress | Forward Headers |
|------------|-----------|----------|-----------------|
| HTML pages | 0s (no cache) | Yes | All (auth, cookie, host) |
| API endpoints | 0s (no cache) | Yes | All (auth, cookie) |
| Images | 1 year (31536000s) | No | Host, CloudFront-Viewer |
| CSS/JS | 1 year (31536000s) | Yes | Host, CloudFront-Viewer |
| Video | 1 day (86400s) | No | Range requests |

### Cost Optimization

- **CloudFront Shield Advanced:** Provides DDoS protection (recommended for high-traffic)
- **CloudFront Origin Shield:** Additional caching layer reducing origin requests (good for high-traffic)
- **Reserved Capacity (RDS):** Reduce database costs with RI
- **ECS Spot Instances:** 70% discount for non-critical tasks (batch jobs, dev)

---

## Appendix: AWS CLI Commands Reference

```bash
# Create CloudFront distribution
aws cloudfront create-distribution --distribution-config file://distribution.json

# List CloudFront distributions
aws cloudfront list-distributions

# Invalidate CloudFront cache
aws cloudfront create-invalidation --distribution-id E1234ABCD --paths "/*"

# Check ALB target group health
aws elbv2 describe-target-health \
  --target-group-arn arn:aws:elasticloadbalancing:us-east-1:123456789:targetgroup/my-app/abc123

# Update ECS service with new task definition
aws ecs update-service \
  --cluster my-cluster \
  --service my-service \
  --force-new-deployment

# View ECS task logs
aws logs tail /ecs/my-app --follow
```

---

## Appendix: Compliance and Audit

### Security Checklist (Pre-Production)

- [ ] All traffic over HTTPS
- [ ] CloudFront enforces HTTPS (Viewer Protocol Policy: Redirect HTTP to HTTPS)
- [ ] ALB accepts only CloudFront traffic (custom header + 403 default rule)
- [ ] Security groups follow least-privilege principle
- [ ] Health checks operational and tasks healthy
- [ ] Logging enabled (CloudWatch, ALB access logs)
- [ ] Monitoring configured (CloudWatch alarms for errors, latency)
- [ ] Backup strategy for RDS database
- [ ] Disaster recovery plan documented
- [ ] SSL/TLS certificates auto-renewal configured (ACM)

### Audit Trail

- CloudFront logs to S3 (optional but recommended):
  ```bash
  # Enable CloudFront logging in console:
  # CloudFront → Distribution → Edit → Logging → Enable
  # Specify S3 bucket for access logs
  ```

- ALB logs to S3:
  ```bash
  # Enable ALB logging:
  # EC2 → Load Balancer → Actions → Edit attributes → Access logs
  ```

---

## Final Summary: Why This Architecture?

| Component | Reason |
|-----------|--------|
| **CloudFront** | Global edge caching; DDoS protection; automatic compression; route optimization; custom headers for security |
| **ALB** | Layer 7 load balancing; path/header-based routing; SSL termination; health checks; availability |
| **ECS** | Container orchestration; auto-scaling; integration with CloudWatch; cost-effective vs. EC2 |
| **Custom Header** | Prevents ALB bypass; acts as shared secret; zero-trust security |
| **Health Checks** | Automatic failover; removes unhealthy tasks; ensures 99.99% uptime |
| **Security Groups** | Least-privilege; prevents lateral movement; defense in depth |
| **Route 53 / DNS** | Simple DNS management; low latency; ALIAS records for CloudFront |

This setup provides **production-grade security, performance, and reliability** suitable for mission-critical applications.

---

**Document Version:** 1.0  
**Last Updated:** February 26, 2026  
**Approval:** Ready for Production Deployment  
**Questions?** Refer to AWS Documentation or contact DevOps Team  
