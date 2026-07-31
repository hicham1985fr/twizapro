<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Customsliders extends Module
{
    public function __construct()
    {
        $this->name = 'customsliders';
        $this->tab = 'front_office_features';
        $this->version = '1.0.0';
        $this->author = 'Yassine Adiouani';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7.0.0',
            'max' => '8.99.99'
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Custom Sliders');
        $this->description = $this->l('Add custom sliders and content to your store.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');
    }

    public function install()
    {
        return parent::install() && 
               $this->registerHook('displayHome');
    }

    public function uninstall()
    {
        return parent::uninstall();
    }

    public function hookDisplayHome()
    {
        // Inline all HTML, CSS, and JS code directly in the hook
        $html = '
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />
        
        <style>
        .ajbh {
            padding: 40px 0 60px 0;
        }
        
        .mfrt {
          max-width: 1300px;
          margin: 0 auto;
          padding: 0 20px;
        }
        
        .kdhw {
          font-family: "Syne", sans-serif !important;
          font-size: 38px;
          font-weight: 700;
          text-align: center;
          margin-bottom: 10px;
          color: #222;
        }
        
        .qpsn {
          font-family: "Poppins", sans-serif !important;
          font-size: 16px;
          color: #555;
          text-align: center;
          margin-bottom: 45px;
          font-weight: 400;
          max-width: 650px;
          margin-left: auto;
          margin-right: auto;
          line-height: 1.6;
        }
        
        .ztgx {
          width: 100%;
          height: auto;
          max-height: 450px;
          object-fit: cover;
          display: block;
          margin-bottom: 80px;
          border-radius: 15px;
        }
        
        .iwxe {
            margin-bottom: 80px;
        }
        
        .lbnc,
        .ynuk {
            position: relative;
        }
        
        .swiper {
          width: 100%;
          padding-top: 10px;
          padding-bottom: 50px;
        }
        
        .swiper-slide {
          display: flex;
          justify-content: center;
          align-items: stretch;
          height: auto;
        }
        
        .pmvc {
          background-color: #1e1e1e;
          border-radius: 18px;
          padding: 25px;
          color: #fff;
          text-align: center;
          transition: transform 0.3s ease, box-shadow 0.3s ease;
          overflow: hidden;
          display: flex;
          flex-direction: column;
          width: 100%;
          min-height: 400px;
        }
        .pmvc:hover { transform: translateY(-6px); box-shadow: 0 10px 20px rgba(0, 0, 0, 0.25); }
        .fhsi { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; padding: 0 5px; flex-shrink: 0; }
        .xdrs { font-size: 15px; font-weight: 600; color: #eee; }
        .ouvb { font-size: 17px; color: #ddd; background-color: #383838; border-radius: 50%; width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .enpq { flex-grow: 1; display: flex; align-items: center; justify-content: center; margin-bottom: 15px; min-height: 250px; }
        .zypc { display: block; max-width: 100%; max-height: 250px; width: auto; height: auto; object-fit: contain; }
        
        /* --- Swiper Navigation/Pagination Base Styles --- */
        .swiper-button-next,
        .swiper-button-prev {
          background-color: rgba(255, 255, 255, 0.9);
          border-radius: 50%;
          width: 40px;
          height: 40px;
          top: 50%;
          transform: translateY(-50%);
          box-shadow: 0 2px 4px rgba(0,0,0,0.1);
          transition: background-color 0.3s ease, opacity 0.3s ease;
          z-index: 10;
        }
        .swiper-button-next:hover,
        .swiper-button-prev:hover {
            background-color: rgba(255, 255, 255, 1);
            opacity: 1;
        }
        .swiper-button-next::after,
        .swiper-button-prev::after {
          color: #222;
          font-size: 16px;
          font-weight: bold;
        }
        .swiper-button-next:hover::after,
        .swiper-button-prev:hover::after { color: #000; }
        
        /* Position arrows overlapping the sides */
        .swiper-button-prev { left: 40px; }
        .swiper-button-next { right: 40px; }
        
        .swiper-pagination-bullet { background-color: #ccc; opacity: 1; width: 10px; height: 10px; transition: background-color 0.3s ease, transform 0.3s ease; }
        .swiper-pagination-bullet-active { background-color: #FFA500; transform: scale(1.2); }
        /* --- End Swiper Base Styles --- */
        
        /* --- Testimonial Section Specific Styles --- */
        .gkxt { margin-bottom: 80px; }
        
        /* Adjust swiper padding for testimonial image overlap */
        .hrec {
            padding-top: 75px;
            padding-bottom: 60px;
            max-width: 850px;
            margin: 0 auto;
        }
        
        .cdop {
            position: relative;
            width: 100%;
            padding-top: 65px;
            margin-right:60px;
            margin-left:60px;
        }
        
        .avbt {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            overflow: hidden;
            position: absolute;
            top: 0;
            left: 50%;
            transform: translateX(-50%);
            border: 5px solid #f8f8f8;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
            z-index: 5;
        }
        .avbt img { display: block; width: 100%; height: 100%; object-fit: cover; }
        
        .sdwq {
            background-color: #1e1e1e;
            color: #e0e0e0;
            border-radius: 20px;
            
            text-align: center;
            font-size: 15px;
            line-height: 1.7;
            font-weight: 400;
            position: relative;
            width: 100%;
            min-height: 350px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        /* Testimonial Swiper Navigation Positioning */
        .hrec .swiper-button-prev,
        .hrec .swiper-button-next {
            top: calc(50% + 32.5px);
            transform: translateY(-50%);
            background-color: rgba(34, 34, 34, 0.7);
        }
         .hrec .swiper-button-prev:hover,
         .hrec .swiper-button-next:hover {
            background-color: rgba(34, 34, 34, 0.9);
         }
        
        .hrec .swiper-button-prev::after,
        .hrec .swiper-button-next::after {
            color: #eee;
        }
        .hrec .swiper-button-prev { left: 15px;  }
        .hrec .swiper-button-next { right: 15px; }
        
        /* Testimonial Pagination */
         .hrec .swiper-pagination {
            bottom: 15px;
         }
         .hrec .swiper-pagination-bullet { background-color: #555; }
         .hrec .swiper-pagination-bullet-active { background-color: #FFA500; }
        
        
        /* --- Artisan Section --- */
        .jfqt { margin-bottom: 60px; }
        .lzrx { display: grid; grid-template-columns: repeat(4, 1fr); gap: 25px; }
        .nyet {
            background-color: #1e1e1e;
            border-radius: 18px;
            height: 200px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            overflow: hidden;
            position: relative;
        }
        .nyet:hover { transform: translateY(-5px); box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2); }
        .nyet img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }
        .nyet:hover img {
            transform: scale(1.05);
        }
        
        
        @media (max-width: 1400px) {
            .hrec .swiper-button-prev { left: 0px; }
            .hrec .swiper-button-next { right: 0px; }
        }
         @media (max-width: 992px) {
             .lzrx { grid-template-columns: repeat(3, 1fr); }
             .hrec { max-width: 700px; padding-top: 65px;}
             .swiper-button-prev { left: 5px; }
             .swiper-button-next { right: 5px; }
              .hrec .swiper-button-prev,
              .hrec .swiper-button-next {
                  width: 38px; height: 38px;
              }
             .hrec .swiper-button-prev::after,
             .hrec .swiper-button-next::after { font-size: 15px; }
             .hrec .swiper-button-prev { left: -10px; }
             .hrec .swiper-button-next { right: -10px; }
         }
        @media (max-width: 768px) {
           .mfrt { padding: 0 15px; }
           .kdhw { font-size: 30px; }
           .qpsn { font-size: 15px; margin-bottom: 35px; }
           .ztgx { margin-bottom: 40px; border-radius: 12px; }
           .iwxe h2 { font-size: 30px; }
           .iwxe p.qpsn { font-size: 14px; margin-bottom: 35px; }
           .pmvc { padding: 20px; min-height: 360px; }
           .zypc { max-height: 200px; }
           .enpq { min-height: 200px; }
           .swiper-button-next, .swiper-button-prev { width: 38px; height: 38px; }
           .swiper-button-next::after, .swiper-button-prev::after { font-size: 16px; }
           .swiper-button-prev { left: 5px; }
           .swiper-button-next { right: 5px; }
           .swiper { padding-bottom: 40px; }
        
           .hrec { padding-top: 55px; padding-bottom: 50px; }
           .cdop { padding-top: 55px; }
           .avbt { width: 110px; height: 110px; }
           .sdwq { padding: 65px 25px 30px 25px; font-size: 14px; min-height: 220px; }
            .hrec .swiper-button-prev,
            .hrec .swiper-button-next {
               top: calc(50% + 27.5px);
               width: 36px; height: 36px;
            }
            .hrec .swiper-button-prev { left: -5px; }
            .hrec .swiper-button-next { right: -5px; }
             .hrec .swiper-pagination { bottom: 10px; }
        
           .lzrx { grid-template-columns: repeat(2, 1fr); gap: 20px; }
           .nyet { height: 180px; }
        }
        @media (max-width: 480px) {
            .mfrt { padding: 0 10px; }
            .kdhw { font-size: 26px; }
            .qpsn { font-size: 14px; margin-bottom: 30px; }
           .iwxe h2 { font-size: 26px; }
           .iwxe p.qpsn { font-size: 13px; margin-bottom: 30px; }
           .pmvc { padding: 15px; min-height: 320px; border-radius: 15px; }
           .zypc { max-height: 160px; }
           .enpq { min-height: 160px; }
           .fhsi { margin-bottom: 15px; }
           .xdrs { font-size: 13px; }
           .ouvb { width: 30px; height: 30px; }
           .swiper-button-next, .swiper-button-prev { width: 36px; height: 36px; }
           .swiper-button-next::after, .swiper-button-prev::after { font-size: 14px; }
           .swiper-button-prev { left: 3px; }
           .swiper-button-next { right: 3px; }
        
           .hrec { padding-top: 45px; padding-bottom: 45px; }
           .cdop { padding-top: 45px; }
           .avbt { width: 90px; height: 90px; }
           .sdwq { padding: 55px 20px 25px 20px; font-size: 13px; line-height: 1.6; min-height: 200px; }
            .hrec .swiper-button-prev,
            .hrec .swiper-button-next {
               top: calc(50% + 22.5px);
               width: 34px; height: 34px;
            }
            .hrec .swiper-button-prev::after,
            .hrec .swiper-button-next::after { font-size: 13px; }
            .hrec .swiper-button-prev { left: 0px; }
            .hrec .swiper-button-next { right: 0px; }
             .hrec .swiper-pagination { bottom: 8px; }
        
            .lzrx { gap: 15px; }
            .nyet { height: 160px; border-radius: 15px; }
        }
        </style>
        
        <div class="ajbh">
          <div class="mfrt">
        
            <img class="ztgx" src="' . $this->_path . 'views/img/slide.png" alt="Banner Produits">
        
            <!-- Best Seller Products Section -->
            
        
            <!-- Popular Products Section -->
            
        
            <!-- Testimonial Section - UPDATED -->
            <div class="gkxt">
                <h2 class="kdhw">Témoignages</h2>
                <p class="qpsn">Découvrez les expériences authentiques de nos artisans et leur succès sur notre marketplace !</p>
                <!-- Swiper Container for Testimonials -->
                <div class="ynuk">
                    <div class="swiper hrec">
                        <div class="swiper-wrapper">
                            <!-- Slide 1 -->
                            <div class="swiper-slide">
                                <div class="cdop">
                                    <div class="avbt">
                                        <img src="' . $this->_path . 'views/img/profile.png" alt="Témoignage Artisan 1">
                                    </div>
                                    <div class="sdwq">
                                        <p>
                                            La coopérative FEMMES DADES se dédie à l\'extraction des huiles essentielles des pétales de roses grâce à un procédé de distillation à la vapeur, garantissant la préservation de leurs arômes exquis et de leurs propriétés bénéfiques. En valorisant cette ressource précieuse, la coopérative crée des produits aromatiques d\'exception tels que parfums, cosmétiques et hydrolats. Engagée dans des pratiques agricoles durables, FEMMES DADES contribue à soutenir l\'économie locale tout en mettant en avant l\'héritage naturel et culturel de la région.   
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <!-- Slide 2 (Example) -->
                             <div class="swiper-slide">
                                 <div class="cdop">
                                    <div class="avbt">
                                        <img src="' . $this->_path . 'views/img/b11.png" alt="Témoignage Artisan 2">
                                    </div>
                                    <div class="sdwq">
                                        <p>
                                            Un autre témoignage inspirant ! Notre coopérative spécialisée dans l\'huile d\'argan a vu ses ventes exploser grâce à la visibilité offerte par cette plateforme. Le processus est simple et l\'équipe de support est toujours réactive. Nous touchons maintenant des clients partout dans le monde. C\'est formidable !
                                        </p>
                                    </div>
                                </div>
                            </div>
                             <!-- Slide 3 (Example) -->
                             <div class="swiper-slide">
                                 <div class="cdop">
                                    <div class="avbt">
                                        <img src="' . $this->_path . 'views/img/b22.png" alt="Témoignage Artisan 3">
                                    </div>
                                    <div class="sdwq">
                                        <p>
                                            En tant que petit producteur de miel de montagne, rejoindre cette marketplace a été une décision clé. Non seulement j\'ai pu présenter mes produits à un public plus large, mais j\'ai aussi appris beaucoup sur le marketing digital grâce aux ressources fournies. Mes revenus ont augmenté de manière significative. Merci !
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Testimonial Navigation -->
                        <div class="swiper-button-next qwer"></div>
                        <div class="swiper-button-prev tyui"></div>
                        <!-- Testimonial Pagination -->
                        <div class="swiper-pagination zxcv"></div>
                    </div>
                </div>
            </div><!-- End Testimonial Section -->
        
        
            <!-- Artisan Section - UPDATED -->
            <div class="jfqt">
                <h2 class="kdhw">Acheter par Vendeurs populaires</h2>
                <p class="qpsn">Découvrez les créations uniques des artisans les plus appréciés.</p>
                <div class="lzrx">
                    <!-- Added images using placeholders -->
                    <div class="nyet"><img src="' . $this->_path . 'views/img/grid3.png" alt="Artisan A"></div>
                    <div class="nyet"><img src="' . $this->_path . 'views/img/grid2.png" alt="Artisan B"></div>
                    <div class="nyet"><img src="' . $this->_path . 'views/img/grid1.png" alt="Artisan C"></div>
                    <div class="nyet"><img src="' . $this->_path . 'views/img/slide.png" alt="Artisan D"></div>
                </div>
            </div><!-- End Artisan Section -->
        
          </div>
        </div>
        
        <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
        
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                // --- Base Swiper Config ---
                const swiperConfigBase = {
                    spaceBetween: 25,
                    loop: true,
                    autoplay: {
                      delay: 3500,
                      disableOnInteraction: false,
                      pauseOnMouseEnter: true,
                    },
                    pagination: {
                        clickable: true,
                    },
                    navigation: {},
                };
            
                // --- Product Slider Config ---
                const productSliderConfig = {
                    ...swiperConfigBase,
                     breakpoints: {
                        320: { slidesPerView: 1, spaceBetween: 15 },
                        580: { slidesPerView: 2, spaceBetween: 20 },
                        992: { slidesPerView: 3, spaceBetween: 25 },
                        1200: { slidesPerView: 4, spaceBetween: 25 }
                    }
                };
            
                // --- Initialize Bestseller Swiper ---
                var bestsellerSwiper = new Swiper(".ubcx", {
                  ...productSliderConfig,
                  pagination: {
                    el: ".yqwe",
                    clickable: true,
                  },
                  navigation: {
                    nextEl: ".kzsx",
                    prevEl: ".lmfp",
                  },
                });
            
                // --- Initialize Popular Swiper ---
                var popularSwiper = new Swiper(".powr", {
                   ...productSliderConfig,
                   pagination: {
                    el: ".ghjo",
                    clickable: true,
                  },
                  navigation: {
                    nextEl: ".xcvb",
                    prevEl: ".asdf",
                  },
                });
            
                // --- Initialize Testimonial Swiper ---
                var testimonialSwiper = new Swiper(".hrec", {
                    spaceBetween: 30,
                    loop: true,
                     autoplay: {
                      delay: 5000,
                      disableOnInteraction: false,
                      pauseOnMouseEnter: true,
                    },
                    slidesPerView: 1,
                    autoHeight: true,
                    pagination: {
                        el: ".zxcv",
                        clickable: true,
                    },
                    navigation: {
                        nextEl: ".qwer",
                        prevEl: ".tyui",
                    },
                });
            });
        </script>
        ';
        
        return $html;
    }
}