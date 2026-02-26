<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>CloudFront Demo - Production Ready Laravel</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            :root {
                --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                --secondary-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
                --dark-bg: linear-gradient(135deg, #0f0c29 0%, #302b63 50%, #24243e 100%);
                --glass-bg: rgba(255, 255, 255, 0.1);
                --text-primary: #ffffff;
                --text-secondary: #e0e0e0;
            }

            body {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
                background: var(--dark-bg);
                color: var(--text-primary);
                line-height: 1.6;
                min-height: 100vh;
                overflow-x: hidden;
                position: relative;
            }

            body::before {
                content: '';
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: radial-gradient(circle at 20% 50%, rgba(102, 126, 234, 0.15) 0%, transparent 50%),
                            radial-gradient(circle at 80% 80%, rgba(245, 87, 108, 0.15) 0%, transparent 50%);
                backdrop-filter: blur(80px);
                pointer-events: none;
            }

            @keyframes slideDown {
                from {
                    opacity: 0;
                    transform: translateY(-20px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }

            @keyframes fadeIn {
                from {
                    opacity: 0;
                }
                to {
                    opacity: 1;
                }
            }

            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(30px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }

            @keyframes glow {
                0%, 100% {
                    box-shadow: 0 0 20px rgba(102, 126, 234, 0.4);
                }
                50% {
                    box-shadow: 0 0 40px rgba(102, 126, 234, 0.6);
                }
            }

            .container {
                max-width: 1200px;
                margin: 0 auto;
                padding: 0 20px;
                position: relative;
                z-index: 1;
            }

            header {
                padding: 20px 0;
                border-bottom: 1px solid rgba(255, 255, 255, 0.1);
                animation: slideDown 0.6s ease-out;
            }

            nav {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 40px;
            }

            .logo {
                font-size: 24px;
                font-weight: 700;
                background: var(--primary-gradient);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                text-decoration: none;
            }

            .nav-links {
                display: flex;
                gap: 30px;
                list-style: none;
                flex: 1;
                justify-content: center;
            }

            .nav-links a {
                color: var(--text-secondary);
                text-decoration: none;
                position: relative;
                font-size: 14px;
                font-weight: 500;
                transition: color 0.3s ease;
            }

            .nav-links a::after {
                content: '';
                position: absolute;
                bottom: -5px;
                left: 0;
                width: 0;
                height: 2px;
                background: var(--primary-gradient);
                transition: width 0.3s ease;
            }

            .nav-links a:hover {
                color: var(--text-primary);
            }

            .nav-links a:hover::after {
                width: 100%;
            }

            .nav-buttons {
                display: flex;
                gap: 15px;
            }

            .btn {
                padding: 10px 20px;
                border: none;
                border-radius: 8px;
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.3s ease;
                text-decoration: none;
                display: inline-block;
            }

            .btn-primary {
                background: var(--primary-gradient);
                color: white;
                box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            }

            .btn-primary:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 25px rgba(102, 126, 234, 0.6);
            }

            .btn-secondary {
                background: transparent;
                border: 1px solid var(--text-secondary);
                color: var(--text-secondary);
            }

            .btn-secondary:hover {
                border-color: var(--text-primary);
                color: var(--text-primary);
                background: rgba(255, 255, 255, 0.05);
            }

            .hero {
                padding: 80px 0;
                text-align: center;
                animation: fadeInUp 0.8s ease-out 0.2s both;
            }

            .hero h1 {
                font-size: 54px;
                font-weight: 800;
                margin-bottom: 20px;
                line-height: 1.2;
                background: linear-gradient(135deg, #ffffff 0%, #e0e0e0 100%);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
            }

            .hero p {
                font-size: 20px;
                color: var(--text-secondary);
                margin-bottom: 40px;
                max-width: 600px;
                margin-left: auto;
                margin-right: auto;
            }

            .hero-buttons {
                display: flex;
                gap: 20px;
                justify-content: center;
                flex-wrap: wrap;
            }

            .features {
                padding: 60px 0;
                animation: fadeInUp 0.8s ease-out 0.4s both;
            }

            .features-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
                gap: 30px;
                margin-top: 40px;
            }

            .feature-card {
                background: var(--glass-bg);
                border: 1px solid rgba(255, 255, 255, 0.15);
                border-radius: 12px;
                padding: 40px 30px;
                backdrop-filter: blur(10px);
                transition: all 0.3s ease;
                position: relative;
                overflow: hidden;
            }

            .feature-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: -100%;
                width: 100%;
                height: 100%;
                background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
                transition: left 0.5s ease;
            }

            .feature-card:hover {
                border-color: rgba(102, 126, 234, 0.5);
                box-shadow: 0 8px 32px rgba(102, 126, 234, 0.2);
                transform: translateY(-10px);
                background: rgba(102, 126, 234, 0.1);
            }

            .feature-card:hover::before {
                left: 100%;
            }

            .feature-icon {
                font-size: 40px;
                margin-bottom: 20px;
            }

            .feature-card h3 {
                font-size: 20px;
                font-weight: 700;
                margin-bottom: 15px;
                color: var(--text-primary);
            }

            .feature-card p {
                color: var(--text-secondary);
                font-size: 14px;
                line-height: 1.8;
            }

            .info-box {
                background: var(--glass-bg);
                border: 1px solid rgba(255, 255, 255, 0.15);
                border-radius: 12px;
                padding: 30px;
                margin-top: 60px;
                backdrop-filter: blur(10px);
                animation: fadeInUp 0.8s ease-out 0.6s both;
            }

            .info-box h3 {
                margin-bottom: 20px;
                font-size: 18px;
            }

            .info-content {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 20px;
                font-size: 14px;
            }

            .info-item {
                display: flex;
                justify-content: space-between;
            }

            .info-label {
                color: var(--text-secondary);
            }

            .info-value {
                color: #667eea;
                font-weight: 600;
            }

            footer {
                border-top: 1px solid rgba(255, 255, 255, 0.1);
                padding: 40px 0;
                text-align: center;
                color: var(--text-secondary);
                font-size: 14px;
                margin-top: 80px;
            }

            footer a {
                color: var(--text-primary);
                text-decoration: none;
                transition: color 0.3s ease;
            }

            footer a:hover {
                color: #667eea;
            }

            @media (max-width: 768px) {
                .nav-links {
                    display: none;
                }

                .hero h1 {
                    font-size: 36px;
                }

                .hero p {
                    font-size: 16px;
                }

                .hero-buttons {
                    flex-direction: column;
                }

                .btn {
                    width: 100%;
                }

                .features-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>
    </head>
    <body>
        <div class="container">
            <header>
                <nav>
                    <a href="{{ url('/') }}" class="logo">CloudFront</a>
                    <div class="nav-links">
                        <a href="#features">Features</a>
                        <a href="#about">About</a>
                        <a href="#docs">Documentation</a>
                    </div>
                    <div class="nav-buttons">
                        @if (Route::has('login'))
                            @auth
                                <a href="{{ url('/dashboard') }}" class="btn btn-primary">Dashboard</a>
                            @else
                                <a href="{{ route('login') }}" class="btn btn-secondary">Login</a>
                                @if (Route::has('register'))
                                    <a href="{{ route('register') }}" class="btn btn-primary">Sign Up</a>
                                @endif
                            @endauth
                        @endif
                    </div>
                </nav>
            </header>

            <section class="hero">
                <h1>Production-Ready Laravel on CloudFront</h1>
                <p>Experience lightning-fast, globally distributed applications with HTTPS enforcement and automatic scaling</p>
                <div class="hero-buttons">
                    <a href="https://laravel.com/docs" target="_blank" class="btn btn-primary">📖 Documentation</a>
                    <a href="https://laravel.com" target="_blank" class="btn btn-secondary">🚀 Learn More</a>
                </div>
            </section>

            <section class="features" id="features">
                <h2 style="font-size: 36px; margin-bottom: 10px;">Powerful Features</h2>
                <p style="color: var(--text-secondary); margin-bottom: 30px;">Everything you need for production deployment</p>
                <div class="features-grid">
                    <div class="feature-card">
                        <div class="feature-icon">⚡</div>
                        <h3>Lightning Fast</h3>
                        <p>CloudFront CDN delivers your content with sub-100ms response times globally</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon">🔒</div>
                        <h3>Secure by Default</h3>
                        <p>HTTPS enforced everywhere with automatic certificates and security headers</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon">📦</div>
                        <h3>Container Native</h3>
                        <p>Docker multi-stage builds optimize size and security for ECS deployment</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon">💪</div>
                        <h3>Auto Scaling</h3>
                        <p>Scale from 1 to thousands of instances automatically based on demand</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon">❤️</div>
                        <h3>Health Checks</h3>
                        <p>Built-in health endpoints ensure 99.99% uptime with automatic recovery</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon">🌍</div>
                        <h3>Global Ready</h3>
                        <p>Deploy across multiple regions with ALB load balancing and instant failover</p>
                    </div>
                </div>
            </section>

            <section class="info-box">
                <h3>Environment Information</h3>
                <div class="info-content">
                    <div class="info-item">
                        <span class="info-label">Environment:</span>
                        <span class="info-value">{{ config('app.env') }}</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">App Name:</span>
                        <span class="info-value">{{ config('app.name') }}</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Laravel Version:</span>
                        <span class="info-value">{{ app()->version() }}</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">PHP Version:</span>
                        <span class="info-value">{{ phpversion() }}</span>
                    </div>
                </div>
            </section>
        </div>

        <footer>
            <p>&copy; {{ date('Y') }} CloudFront Demo. Built with Laravel, Docker, and AWS.</p>
        </footer>
    </body>
</html>
