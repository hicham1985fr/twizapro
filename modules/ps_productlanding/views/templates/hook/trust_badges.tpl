
{**
 * Front-office template: Trust Badges section.
 *
 * Displays trust indicators between Features and Reviews.
 * SVG icons in orange theme color (#e67e22).
 *}

<style>
.ps-landing-trust {
    padding: 30px 0;
    background: #fff;
}
.ps-landing-trust-grid {
    display: flex;
    justify-content: center;
    gap: 40px;
    max-width: 900px;
    margin: 0 auto;
    flex-wrap: wrap;
}
.ps-landing-trust-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 8px;
    min-width: 140px;
}
.ps-landing-trust-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #fef5ec;
    border: 2px solid #f5d6b8;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.ps-landing-trust-icon:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(230, 126, 34, 0.2);
}
.ps-landing-trust-icon svg {
    width: 28px;
    height: 28px;
}
.ps-landing-trust-title {
    font-size: 0.9rem;
    font-weight: 700;
    color: #232323;
    margin: 0;
}
.ps-landing-trust-desc {
    font-size: 0.78rem;
    color: #888;
    margin: 0;
    line-height: 1.3;
}

@media (max-width: 767px) {
    .ps-landing-trust {
        padding: 20px 0;
    }
    .ps-landing-trust-grid {
        gap: 14px 20px;
    }
    .ps-landing-trust-item {
        min-width: 120px;
        flex: 0 0 calc(50% - 20px);
    }
    .ps-landing-trust-icon {
        width: 52px;
        height: 52px;
    }
    .ps-landing-trust-icon svg {
        width: 24px;
        height: 24px;
    }
}
</style>

<section class="ps-landing-trust">
    <div class="container">
        <div class="ps-landing-trust-grid">

            {* Free Delivery *}
            <div class="ps-landing-trust-item">
                <div class="ps-landing-trust-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#e67e22" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="1" y="3" width="15" height="13" rx="1"/>
                        <polygon points="16,8 20,8 23,11 23,16 16,16"/>
                        <circle cx="5.5" cy="18.5" r="2.5"/>
                        <circle cx="18.5" cy="18.5" r="2.5"/>
                    </svg>
                </div>
                <p class="ps-landing-trust-title">{l s='Livraison Gratuite' mod='ps_productlanding'}</p>
                <p class="ps-landing-trust-desc">{l s='Partout au Maroc' mod='ps_productlanding'}</p>
            </div>

            {* Cash on Delivery *}
            <div class="ps-landing-trust-item">
                <div class="ps-landing-trust-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#e67e22" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="1" y="4" width="22" height="16" rx="2"/>
                        <circle cx="12" cy="12" r="4"/>
                        <line x1="1" y1="8" x2="4" y2="8"/>
                        <line x1="20" y1="8" x2="23" y2="8"/>
                        <line x1="1" y1="16" x2="4" y2="16"/>
                        <line x1="20" y1="16" x2="23" y2="16"/>
                    </svg>
                </div>
                <p class="ps-landing-trust-title">{l s='Paiement à la livraison' mod='ps_productlanding'}</p>
                <p class="ps-landing-trust-desc">{l s='Payez en toute confiance' mod='ps_productlanding'}</p>
            </div>

            {* Free Returns *}
            <div class="ps-landing-trust-item">
                <div class="ps-landing-trust-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#e67e22" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="1,4 1,10 7,10"/>
                        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
                    </svg>
                </div>
                <p class="ps-landing-trust-title">{l s='Retour Gratuit' mod='ps_productlanding'}</p>
                <p class="ps-landing-trust-desc">{l s='Satisfait ou remboursé' mod='ps_productlanding'}</p>
            </div>

            {* Quality Guarantee *}
            <div class="ps-landing-trust-item">
                <div class="ps-landing-trust-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#e67e22" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2L15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26Z"/>
                        <polyline points="8.5,12.5 11,15 16,10" stroke-width="2"/>
                    </svg>
                </div>
                <p class="ps-landing-trust-title">{l s='Qualité Garantie' mod='ps_productlanding'}</p>
                <p class="ps-landing-trust-desc">{l s='Produits testés et approuvés' mod='ps_productlanding'}</p>
            </div>

        </div>
    </div>
</section>
