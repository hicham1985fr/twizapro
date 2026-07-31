<?php
// Database connection parameters
$servername = "localhost";
$username = "u811419378_user_dev";
$password = "14HJD>!Zh";
$dbname = "u811419378_dev";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set character encoding
$conn->set_charset("utf8");

// Pagination settings
$sellers_per_page = 9; // 3 shops per row × 3 rows
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $sellers_per_page;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hadaya Artisanat</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #111753;
            --secondary-color: #F19C38;
            --dark-color: #111;
            --light-color: #fff;
            --gray-color: #fff;
            --border-color: #e0e0e0;
            --text-color: #333;
            --shadow-sm: 0 2px 10px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 12px rgba(0,0,0,0.08);
            --shadow-lg: 0 8px 20px rgba(0,0,0,0.12);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background-color: #f9f9f9;
            color: var(--text-color);
        }

        .container {
            width: 100%;
         
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Top black navbar */
        .top-navbar {
            background-color: var(--dark-color);
            color: var(--light-color);
            padding: 8px 0;
        }

        .top-navbar .container {
            display: flex;
            justify-content: flex-end;
        }

        .top-navbar a {
            color: var(--light-color);
            text-decoration: none;
            margin-left: 20px;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            font-weight: 500;
            letter-spacing: 0.2px;
            transition: var(--transition);
        }

        .top-navbar a:hover {
            color: var(--secondary-color);
        }

        .top-navbar a i {
            margin-right: 8px;
        }

        /* Main header */
        .main-header {
            background-color: var(--primary-color);
            padding: 15px 0;
            box-shadow: var(--shadow-md);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .logo-container {
            display: flex;
            align-items: center;
        }

        .logo {
            height: 50px;
            border-radius: 6px;
            transition: var(--transition);
        }

        .logo:hover {
            transform: scale(1.05);
        }

        /* Search bar */
        .search-container {
            flex: 1;
            max-width: 700px;
            margin: 0 15px;
        }

        .search-bar {
            width: 100%;
            display: flex;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .search-input {
            flex: 1;
            padding: 14px 18px;
            border: none;
            font-size: 16px;
            outline: none;
            border-radius: 8px 0 0 8px;
        }

        .search-button {
            background-color: var(--secondary-color);
            color: var(--light-color);
            border: none;
            border-radius: 0 8px 8px 0;
            padding: 12px 24px;
            cursor: pointer;
            font-weight: 600;
            font-size: 15px;
            letter-spacing: 0.5px;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .search-button:hover {
            background-color: #e08b27;
        }

        /* Icon links */
        .icon-links {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .icon-link {
            color: var(--light-color);
            font-size: 22px;
            position: relative;
            padding: 8px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .icon-link:hover {
            background-color: rgba(255, 255, 255, 0.1);
            transform: translateY(-3px);
        }

        .cart-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--secondary-color);
            color: var(--light-color);
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 11px;
            font-weight: bold;
        }

        /* Navigation menu */
        .navigation {
            background-color: var(--primary-color);
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding: 0;
        }

        .nav-container {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .nav-links {
            display: flex;
            list-style: none;
            flex-wrap: wrap;
            justify-content: center;
        }

        .nav-links li {
            margin: 0 15px;
        }

        .nav-links a {
            color: var(--light-color);
            text-decoration: none;
            font-weight: 600;
            padding: 16px 0;
            display: inline-block;
            letter-spacing: 0.3px;
            position: relative;
            transition: var(--transition);
        }
        
        .nav-links a:after {
            content: '';
            position: absolute;
            width: 0;
            height: 3px;
            background: var(--secondary-color);
            bottom: 10px;
            left: 0;
            transition: width 0.3s;
        }
        
        .nav-links a:hover {
            color: var(--secondary-color);
        }
        
        .nav-links a:hover:after {
            width: 100%;
        }

        /* Page title section */
        .page-title-section {
            background: linear-gradient(45deg, var(--primary-color), #2A359C);
            padding: 40px 0;
            text-align: center;
            color: var(--light-color);
            margin-bottom: 40px;
        }

        .page-title {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .page-subtitle {
            font-size: 16px;
            max-width: 700px;
            margin: 0 auto;
            opacity: 0.9;
        }

        /* Seller grid styles */
        .seller-section {
            padding: 20px 0 50px;
        }

        .seller-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 30px;
            margin-bottom: 40px;
        }
        
        .seller-card {
            background-color: var(--light-color);
            border-radius: 12px;
            box-shadow: var(--shadow-sm);
            transition: var(--transition);
            overflow: hidden;
            display: block;
            text-decoration: none;
            position: relative;
            cursor: pointer;
            border: 1px solid var(--border-color);
            height: 100%;
        }
        
        .seller-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
            border-color: transparent;
        }
        
        .seller-logo-container {
            padding: 25px;
            display: flex;
            justify-content: center;
            align-items: center;
            background-color: var(--gray-color);
            height: 300px;
            transition: var(--transition);
        }
        
        .seller-card:hover .seller-logo-container {
            background-color: #f2f2f2;
        }
        
        .seller-logo {
            width: 400px;
            height: 300px;
            display: flex;
            justify-content: center;
            align-items: center;
            transition: var(--transition);
        }
        
        .seller-card:hover .seller-logo {
            transform: scale(1.05);
        }
        
        .seller-logo img {
            width:400px;
            height: 300px;
            object-fit: contain;
            border-radius: 10px;
            box-shadow: var(--shadow-sm);
        }
        
        .logo-placeholder {
            width: 160px;
            height: 160px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--primary-color), #303aa0);
            color: var(--light-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 60px;
            font-weight: bold;
            box-shadow: var(--shadow-sm);
        }
        
        .shop-name-container {
            padding: 18px 20px;
            text-align: center;
            border-top: 1px solid var(--border-color);
            position: relative;
            background-color: #f5f5f5;
        }
        
        .shop-name-container:before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 3px;
            background-color: var(--secondary-color);
            transition: var(--transition);
        }
        
        .seller-card:hover .shop-name-container:before {
            width: 80%;
        }
        
        .shop-name {
            margin: 0;
            font-size: 17px;
            color: var(--text-color);
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            line-height: 1.4;
            transition: var(--transition);
        }
        
        .seller-card:hover .shop-name {
            color: var(--primary-color);
        }
        
        /* Pagination styles */
        .pagination {
            display: flex;
            justify-content: center;
            margin: 40px 0 20px;
            list-style: none;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .pagination li {
            margin: 5px;
        }
        
        .pagination a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 45px;
            height: 45px;
            border-radius: 8px;
            background-color: var(--light-color);
            color: var(--text-color);
            text-decoration: none;
            font-weight: 500;
            box-shadow: var(--shadow-sm);
            transition: var(--transition);
        }
        
        .pagination a:hover {
            background-color: #f2f2f2;
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }
        
        .pagination a.active {
            background-color: var(--primary-color);
            color: var(--light-color);
        }
        
        .pagination a.disabled {
            color: #c0c0c0;
            pointer-events: none;
            opacity: 0.7;
        }
        
        .no-sellers {
            padding: 50px 30px;
            text-align: center;
            color: #5e6c84;
            background-color: var(--light-color);
            border-radius: 12px;
            margin: 20px auto;
            max-width: 600px;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
        }

        /* Footer */
        .footer {
            background-color: var(--primary-color);
            color: var(--light-color);
            padding: 60px 0 30px;
            margin-top: 40px;
        }

        .footer-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 40px;
        }

        .footer-col h3 {
            font-size: 18px;
            margin-bottom: 20px;
            position: relative;
            padding-bottom: 10px;
        }

        .footer-col h3:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 40px;
            height: 3px;
            background-color: var(--secondary-color);
        }

        .footer-col ul {
            list-style: none;
        }

        .footer-col ul li {
            margin-bottom: 12px;
        }

        .footer-col ul li a {
            color: #d1d1d1;
            text-decoration: none;
            transition: var(--transition);
            display: block;
        }

        .footer-col ul li a:hover {
            color: var(--secondary-color);
            transform: translateX(5px);
        }

        .footer-col p {
            line-height: 1.6;
            color: #d1d1d1;
            margin-bottom: 20px;
        }

        .social-links {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .social-link {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background-color: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transition: var(--transition);
            color: var(--light-color);
            text-decoration: none;
        }

        .social-link:hover {
            background-color: var(--secondary-color);
            transform: translateY(-5px);
        }

        .copyright {
            text-align: center;
            padding-top: 30px;
            margin-top: 40px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: #a1a1a1;
            font-size: 14px;
        }

        /* Mobile menu */
        .mobile-menu-btn {
            display: none;
            background: transparent;
            border: none;
            color: var(--light-color);
            font-size: 24px;
            cursor: pointer;
            transition: var(--transition);
        }

        .mobile-menu-btn:hover {
            color: var(--secondary-color);
        }
        
        /* Responsive adjustments */
        @media (max-width: 1024px) {
            .header-container {
                padding: 10px 0;
            }
            
            .search-container {
                margin: 0 10px;
            }
            
            .nav-links li {
                margin: 0 10px;
            }
        }
        
        @media (max-width: 992px) {
            .header-container {
                flex-wrap: wrap;
                justify-content: space-between;
            }
            
            .search-container {
                order: 3;
                margin: 15px 0 0;
                max-width: 100%;
                flex-basis: 100%;
            }
            
            .nav-links a {
                padding: 12px 0;
            }
            
            .page-title {
                font-size: 28px;
            }
        }
        
        @media (max-width: 768px) {
            .mobile-menu-btn {
                display: block;
                order: 3;
            }
            
            .icon-links {
                order: 2;
            }
            
            .search-container {
                order: 4;
            }
            
            .navigation {
                display: none; /* This would be toggled with JavaScript */
            }
            
            .nav-container {
                flex-direction: column;
                align-items: flex-start;
                padding: 15px 0;
            }
            
            .nav-links {
                flex-direction: column;
                width: 100%;
            }
            
            .nav-links li {
                margin: 0;
                width: 100%;
                border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            }
            
            .nav-links a {
                padding: 15px 0;
                display: block;
            }
            
            .seller-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 20px;
            }
            
            .seller-logo-container {
                height: 180px;
                padding: 20px;
            }
            
            .seller-logo, .seller-logo img, .logo-placeholder {
                width: 140px;
                height: 140px;
            }
            
            .logo-placeholder {
                font-size: 50px;
            }
            
            .footer-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 576px) {
            .top-navbar .container {
                justify-content: center;
                flex-wrap: wrap;
            }
            
            .top-navbar a {
                margin: 5px 10px;
                font-size: 12px;
            }
            
            .page-title-section {
                padding: 30px 0;
            }
            
            .page-title {
                font-size: 24px;
            }
            
            .seller-grid {
                grid-template-columns: 1fr;
            }
            
            .footer-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Top black navbar -->
    <div class="top-navbar">
        <div class="container">
            <a href="#"><i class="fas fa-map-marker-alt"></i> Localisateur</a>
            <a href="#"><i class="fas fa-truck"></i> Suivre votre commande</a>
            <a href="#"><i class="fas fa-user"></i> Mon compte</a>
            <a href="#"><i class="fas fa-store"></i> Devenir vendeur</a>
        </div>
    </div>

    <!-- Main header with logo, search and icons -->
    <header class="main-header">
        <div class="container header-container">
            <div class="logo-container">
                <img src="https://twiza.ma/hadaya/img/logo-17343573728.jpg" alt="Hadaya Artisanat" class="logo">
            </div>

            <button class="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>

            <div class="search-container">
                <div class="search-bar">
                    <input type="text" class="search-input" placeholder="Rechercher un produit ici...">
                    <button class="search-button"><i class="fas fa-search"></i> Chercher</button>
                </div>
            </div>

            <div class="icon-links">
                <a href="#" class="icon-link">
                    <i class="far fa-heart"></i>
                    <span class="cart-count">0</span>
                </a>
                <a href="#" class="icon-link">
                    <i class="fas fa-shopping-cart"></i>
                    <span class="cart-count">0</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Navigation menu -->
    <nav class="navigation">
        <div class="container nav-container">
            <ul class="nav-links">
                <li><a href="#">Accueil</a></li>
                <li><a href="#">Produits de salons</a></li>
                <li><a href="#">Nos stores</a></li>
                <li><a href="#">Salons Hadaya</a></li>
                <li><a href="#">À propos</a></li>
                <li><a href="#">Contact</a></li>
            </ul>
        </div>
    </nav>
<br>
<!-- Image Slider Section -->
<section class="slider-section">
    <div class="container">
        <div class="image-slider">
            <div class="slider-container">
                <div class="slider-track">
                    <div class="slide active">
                        <img src="https://twiza.ma/hadaya/modules/cp_imageslider/views/img/df6df055b9c0466057496e07727649232f5dea10_24.png" alt="Artisanat marocain">
                        <div class="slide-content">
                            <h2>Artisanat Authentique</h2>
                            <p>Découvrez les trésors de l'artisanat marocain</p>
                            <a href="#" class="slider-btn">Explorer</a>
                        </div>
                    </div>
                    <div class="slide">
                        <img src="https://twiza.ma/hadaya/modules/cp_imageslider/views/img/df6df055b9c0466057496e07727649232f5dea10_24.png" alt="Collections artisanales">
                        <div class="slide-content">
                            <h2>Collections Uniques</h2>
                            <p>Des pièces artisanales créées avec passion</p>
                            <a href="#" class="slider-btn">Voir plus</a>
                        </div>
                    </div>
                    <div class="slide">
                        <img src="https://twiza.ma/hadaya/modules/cp_imageslider/views/img/df6df055b9c0466057496e07727649232f5dea10_24.png" alt="Artisans marocains">
                        <div class="slide-content">
                            <h2>Rencontrez Nos Artisans</h2>
                            <p>Le savoir-faire traditionnel à l'honneur</p>
                            <a href="#" class="slider-btn">Découvrir</a>
                        </div>
                    </div>
                </div>
                
                <!-- Navigation arrows -->
                <button class="slider-arrow prev-arrow">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button class="slider-arrow next-arrow">
                    <i class="fas fa-chevron-right"></i>
                </button>
                
                <!-- Dots navigation -->
                <div class="slider-dots">
                    <span class="dot active" data-slide="0"></span>
                    <span class="dot" data-slide="1"></span>
                    <span class="dot" data-slide="2"></span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CSS for the slider (add this to your style section) -->
<style>
    /* Slider styles */
    .slider-section {
        margin-bottom: 40px;
    }
    
    .image-slider {
        position: relative;
        margin: 0 auto;
        overflow: hidden;
    }
    
    .slider-container {
        position: relative;
        width: 100%;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: var(--shadow-md);
    }
    
    .slider-track {
        display: flex;
        transition: transform 0.5s ease-in-out;
        height: 500px;
    }
    
    .slide {
        min-width: 100%;
        position: relative;
        display: none;
    }
    
    .slide.active {
        display: block;
    }
    
    .slide img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    
    .slide-content {
        position: absolute;
        bottom: 0;
        left: 0;
        width: 100%;
        padding: 30px;
        background: linear-gradient(to top, rgba(0,0,0,0.7), transparent);
        color: white;
        transition: all 0.3s ease;
    }
    
    .slide-content h2 {
        font-size: 32px;
        margin-bottom: 10px;
        transform: translateY(20px);
        opacity: 0;
        transition: all 0.5s ease 0.1s;
    }
    
    .slide-content p {
        font-size: 18px;
        margin-bottom: 20px;
        transform: translateY(20px);
        opacity: 0;
        transition: all 0.5s ease 0.2s;
    }
    
    .slide.active .slide-content h2,
    .slide.active .slide-content p {
        transform: translateY(0);
        opacity: 1;
    }
    
    .slider-btn {
        display: inline-block;
        padding: 12px 25px;
        background-color: var(--secondary-color);
        color: white;
        text-decoration: none;
        border-radius: 5px;
        font-weight: 600;
        transform: translateY(20px);
        opacity: 0;
        transition: all 0.5s ease 0.3s;
    }
    
    .slide.active .slider-btn {
        transform: translateY(0);
        opacity: 1;
    }
    
    .slider-btn:hover {
        background-color: #e08b27;
    }
    
    /* Slider arrows */
    .slider-arrow {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background-color: rgba(255, 255, 255, 0.3);
        border: none;
        color: white;
        font-size: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s;
        z-index: 10;
    }
    
    .slider-arrow:hover {
        background-color: var(--secondary-color);
    }
    
    .prev-arrow {
        left: 20px;
    }
    
    .next-arrow {
        right: 20px;
    }
    
    /* Dots navigation */
    .slider-dots {
        position: absolute;
        bottom: 20px;
        left: 50%;
        transform: translateX(-50%);
        display: flex;
        gap: 10px;
        z-index: 10;
    }
    
    .dot {
        width: 12px;
        height: 12px;
        border-radius: 50%;
        background-color: rgba(255, 255, 255, 0.5);
        cursor: pointer;
        transition: all 0.3s;
    }
    
    .dot.active, .dot:hover {
        background-color: var(--secondary-color);
        transform: scale(1.2);
    }
    
    /* Responsive adjustments */
    @media (max-width: 992px) {
        .slider-track {
            height: 400px;
        }
        
        .slide-content h2 {
            font-size: 28px;
        }
        
        .slide-content p {
            font-size: 16px;
        }
    }
    
    @media (max-width: 768px) {
        .slider-track {
            height: 350px;
        }
        
        .slide-content {
            padding: 20px;
        }
        
        .slide-content h2 {
            font-size: 24px;
        }
        
        .slider-arrow {
            width: 40px;
            height: 40px;
            font-size: 16px;
        }
    }
    
    @media (max-width: 576px) {
        .slider-track {
            height: 300px;
        }
        
        .slide-content h2 {
            font-size: 20px;
            margin-bottom: 5px;
        }
        
        .slide-content p {
            font-size: 14px;
            margin-bottom: 10px;
        }
        
        .slider-btn {
            padding: 8px 16px;
            font-size: 14px;
        }
        
        .slider-arrow {
            width: 35px;
            height: 35px;
            font-size: 14px;
        }
    }
</style>

<!-- JavaScript for the slider (add this right before the closing body tag) -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const slides = document.querySelectorAll('.slide');
        const dots = document.querySelectorAll('.dot');
        const prevBtn = document.querySelector('.prev-arrow');
        const nextBtn = document.querySelector('.next-arrow');
        
        let currentSlide = 0;
        const slideCount = slides.length;
        
        // Initialize the slider
        function initSlider() {
            // Hide all slides except the first one
            slides.forEach((slide, index) => {
                if (index !== 0) {
                    slide.classList.remove('active');
                }
            });
            
            // Start auto slider
            startAutoSlide();
        }
        
        // Function to show a specific slide
        function showSlide(n) {
            // Remove active class from all slides and dots
            slides.forEach(slide => slide.classList.remove('active'));
            dots.forEach(dot => dot.classList.remove('active'));
            
            // Add active class to the current slide and dot
            slides[n].classList.add('active');
            dots[n].classList.add('active');
            
            // Update current slide index
            currentSlide = n;
        }
        
        // Function for next slide
        function nextSlide() {
            let next = currentSlide + 1;
            if (next >= slideCount) next = 0;
            showSlide(next);
        }
        
        // Function for previous slide
        function prevSlide() {
            let prev = currentSlide - 1;
            if (prev < 0) prev = slideCount - 1;
            showSlide(prev);
        }
        
        // Auto slider
        let autoSlider;
        
        function startAutoSlide() {
            autoSlider = setInterval(nextSlide, 5000); // Change slide every 5 seconds
        }
        
        function stopAutoSlide() {
            clearInterval(autoSlider);
        }
        
        // Event listeners
        prevBtn.addEventListener('click', () => {
            prevSlide();
            stopAutoSlide();
            startAutoSlide();
        });
        
        nextBtn.addEventListener('click', () => {
            nextSlide();
            stopAutoSlide();
            startAutoSlide();
        });
        
        // Dot navigation
        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                showSlide(index);
                stopAutoSlide();
                startAutoSlide();
            });
        });
        
        // Pause auto slider when hovering over the slider
        const sliderContainer = document.querySelector('.slider-container');
        
        sliderContainer.addEventListener('mouseenter', stopAutoSlide);
        sliderContainer.addEventListener('mouseleave', startAutoSlide);
        
        // Initialize the slider
        initSlider();
    });
</script>

    <!-- Page title section 
    <div class="page-title-section">
        <div class="container">
            <h1 class="page-title">Nos Artisans Partenaires</h1>
            <p class="page-subtitle">Découvrez notre collection d'artisans marocains exceptionnels et leurs créations authentiques</p>
        </div>
    </div>-->

    <!-- Seller grid section with pagination -->
    <section class="seller-section">
        <div class="container">
            <?php
            // Count total number of sellers
            $count_sql = "SELECT COUNT(DISTINCT id_seller) as total_sellers 
                        FROM ps01_ets_mp_seller 
                        WHERE id_shop_category = 1";
            $count_result = $conn->query($count_sql);
            $total_sellers = $count_result->fetch_assoc()['total_sellers'];
            
            // Calculate total pages
            $total_pages = ceil($total_sellers / $sellers_per_page);
            
            // Make sure current page is valid
            if ($current_page < 1) {
                $current_page = 1;
            } elseif ($current_page > $total_pages && $total_pages > 0) {
                $current_page = $total_pages;
            }
            
            // Get sellers for current page
            $sellers_sql = "SELECT DISTINCT s.id_seller, s.shop_logo 
                            FROM ps01_ets_mp_seller s
                            WHERE s.id_shop_category = 1
                            ORDER BY s.id_seller
                            LIMIT $offset, $sellers_per_page";
                            
            $sellers_result = $conn->query($sellers_sql);

            if ($sellers_result->num_rows > 0) {
                echo '<div class="seller-grid">';
                
                // Process each seller
                while($seller = $sellers_result->fetch_assoc()) {
                    $seller_id = $seller["id_seller"];
                    $shop_logo = $seller["shop_logo"];
                    
                    // Get only language 1 for this seller
                    $lang_sql = "SELECT shop_name 
                                FROM ps01_ets_mp_seller_lang 
                                WHERE id_seller = $seller_id AND id_lang = 1
                                LIMIT 1";
                    
                    $lang_result = $conn->query($lang_sql);
                    $shop_name = ($lang_result->num_rows > 0) ? $lang_result->fetch_assoc()["shop_name"] : "Unknown Shop";
                    
                    // Format shop name for URL (convert to lowercase, replace spaces with hyphens)
                    $url_shop_name = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $shop_name), '-'));
                    
                    // Make the entire card a clickable link with format: shops/ID-shop-name
                    echo '<a href="https://twiza.ma/shops/' . $seller_id . '-' . $url_shop_name . '" class="seller-card">';
                    
                    // Logo container
                    echo '<div class="seller-logo-container">';
                    
                    // Display the logo
                    echo '<div class="seller-logo">';
                    if (!empty($shop_logo)) {
                        echo '<img src="https://twiza.ma/img/mp_seller/' . htmlspecialchars($shop_logo) . '" alt="' . htmlspecialchars($shop_name) . '" width="160" height="160">';
                    } else {
                        // Display first letter of shop name as logo placeholder
                        $first_letter = mb_substr($shop_name, 0, 1, 'UTF-8');
                        echo '<div class="logo-placeholder">' . htmlspecialchars($first_letter) . '</div>';
                    }
                    echo '</div>';
                    echo '</div>'; // End logo container
                    
                    // Shop name container
                    echo '<div class="shop-name-container">';
                    echo '<h3 class="shop-name">' . htmlspecialchars($shop_name) . '</h3>';
                    echo '</div>'; // End shop name container
                    
                    echo '</a>'; // End seller-card link
                }
                
                echo '</div>'; // End seller-grid
                
                // Display pagination if there's more than one page
                if ($total_pages > 1) {
                    echo '<ul class="pagination">';
                    
                    // Previous button
                    if ($current_page > 1) {
                        echo '<li><a href="?page=' . ($current_page - 1) . '"><i class="fas fa-chevron-left"></i></a></li>';
                    } else {
                        echo '<li><a class="disabled" href="#"><i class="fas fa-chevron-left"></i></a></li>';
                    }
                    
                    // Page numbers
                    $start_page = max(1, $current_page - 2);
                    $end_page = min($start_page + 4, $total_pages);
                    
                    if ($start_page > 1) {
                        echo '<li><a href="?page=1">1</a></li>';
                        if ($start_page > 2) {
                            echo '<li><a class="disabled" href="#">...</a></li>';
                        }
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        if ($i == $current_page) {
                            echo '<li><a class="active" href="#">' . $i . '</a></li>';
                        } else {
                            echo '<li><a href="?page=' . $i . '">' . $i . '</a></li>';
                        }
                    }
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li><a class="disabled" href="#">...</a></li>';
                        }
                        echo '<li><a href="?page=' . $total_pages . '">' . $total_pages . '</a></li>';
                    }
                    
                    // Next button
                    if ($current_page < $total_pages) {
                        echo '<li><a href="?page=' . ($current_page + 1) . '"><i class="fas fa-chevron-right"></i></a></li>';
                    } else {
                        echo '<li><a class="disabled" href="#"><i class="fas fa-chevron-right"></i></a></li>';
                    }
                    
                    echo '</ul>';
                }
            } else {
                echo '<div class="no-sellers">Aucun vendeur trouvé.</div>';
            }

            // Close connection
            $conn->close();
            ?>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-container">
                <div class="footer-col">
                    <h3>À propos</h3>
                    <p>Hadaya Artisanat est une plateforme dédiée à la promotion de l'artisanat marocain authentique, reliant les artisans aux clients du monde entier.</p>
                    <div class="social-links">
                        <a href="#" class="social-link"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="social-link"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="social-link"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="social-link"><i class="fab fa-youtube"></i></a>
                    </div>
                </div>
                <div class="footer-col">
                    <h3>Informations</h3>
                    <ul>
                        <li><a href="#">À propos de nous</a></li>
                        <li><a href="#">Politique de confidentialité</a></li>
                        <li><a href="#">Conditions d'utilisation</a></li>
                        <li><a href="#">Livraison et retours</a></li>
                        <li><a href="#">FAQ</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h3>Mon compte</h3>
                    <ul>