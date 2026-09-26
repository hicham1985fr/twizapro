{**
 * SURCHARGE DU THÈME ENFANT — landingpagecod 1.3.0, bandeau de confiance.
 *
 * COPIE DE modules/landingpagecod/views/templates/hook/trust_badges.tpl
 * MOINS UNE SEULE CARTE : « Qualité Garantie / Produits testés et approuvés ».
 *
 * POURQUOI ELLE PART. C'est une affirmation de conformité, et rien ne la
 * soutient : aucun produit de ce catalogue n'a de rapport de test, et le
 * système de vignettes a justement été construit pour qu'une affirmation de
 * ce genre passe par un parcours d'attestation qui enregistre sa base de
 * vérification, sa date d'expiration et son retrait. Une carte de gabarit
 * contourne ce parcours et l'affirme pour les 23 produits qui portent une
 * landing page, sans base et sans possibilité de retrait.
 *
 * LES DEUX AUTRES CARTES RESTENT, parce qu'elles sont vraies : la livraison
 * est gratuite partout au Maroc et le paiement se fait à la livraison.
 *
 * CE QUI N'A PAS ÉTÉ ÉCRIT À LA PLACE. « Contrôle à la réception par TWIZA »
 * serait exact pour ce qui passe par une session de réception — il y en a 7 —
 * et faux pour le reste du catalogue. Le remplacement attend une décision du
 * propriétaire ; le retrait, lui, n'attend rien.
 *
 * SI LE MODULE CHANGE, CE FICHIER MENT. Test de surveillance par empreinte :
 *   tests/harness/wave-a-suite.php → landingpagecod_upstream_template_unchanged
 *   empreinte amont attendue : 5c6dd979eb45eb5877dbaf05edff8448cb437a00
 *}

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
                <p class="ps-landing-trust-title">{l s='Livraison Gratuite' mod='landingpagecod'}</p>
                <p class="ps-landing-trust-desc">{l s='Partout au Maroc' mod='landingpagecod'}</p>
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
                <p class="ps-landing-trust-title">{l s='Paiement à la livraison' mod='landingpagecod'}</p>
                <p class="ps-landing-trust-desc">{l s='Payez en toute confiance' mod='landingpagecod'}</p>
            </div>


        </div>
    </div>
</section>
