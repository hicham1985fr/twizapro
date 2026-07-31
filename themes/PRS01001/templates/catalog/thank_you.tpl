{extends file=$layout}

{block name='content'}
  <div class="thank-you-page">
    <div class="thank-you-container">
      <div class="thank-you-message">
        <h1>{l s='Thank You for Your Order!' d='Shop.Theme.Catalog'}</h1>
        <p>{l s='We appreciate your purchase and are processing your order.' d='Shop.Theme.Catalog'}</p>
        <p>{l s='You will receive an email confirmation shortly with your order details.' d='Shop.Theme.Catalog'}</p>
        <div class="thank-you-actions">
          <a href="{$link->getPageLink('index')}" class="btn btn-primary">{l s='Back to Home' d='Shop.Theme.Actions'}</a>
          <a href="{$link->getPageLink('order-history')}" class="btn btn-secondary">{l s='View My Orders' d='Shop.Theme.Actions'}</a>
        </div>
      </div>
      <div class="thank-you-image">
        <img src="{$media_url}/images/thank-you-image.jpg" alt="{l s='Thank You' d='Shop.Theme.Catalog'}" />
      </div>
    </div>
  </div>
  
  <style>
    .thank-you-page {
      background-color: #f4f4f4;
      padding: 50px 0;
      font-family: 'Cairo', 'Inter', sans-serif;
    }

    .thank-you-container {
      display: flex;
      align-items: center;
      justify-content: center;
      max-width: 1200px;
      margin: 0 auto;
      padding: 30px;
      background-color: #fff;
      border-radius: 10px;
      box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
      flex-direction: column;
      text-align: center;
    }

    .thank-you-message h1 {
      font-size: 2.5rem;
      color: #EA6B12;
      margin-bottom: 20px;
      font-weight: 700;
    }

    .thank-you-message p {
      font-size: 1.2rem;
      color: #555;
      margin-bottom: 20px;
    }

    .thank-you-actions {
      margin-top: 30px;
      display: flex;
      gap: 20px;
      justify-content: center;
    }

    .thank-you-actions .btn {
      padding: 12px 30px;
      font-size: 1rem;
      font-weight: 600;
      border-radius: 50px;
      text-transform: uppercase;
      letter-spacing: 1px;
      transition: all 0.3s ease;
    }

    .thank-you-actions .btn-primary {
      background: #EA6B12;
      color: #fff;
    }

    .thank-you-actions .btn-primary:hover {
      background: #D65A0B;
    }

    .thank-you-actions .btn-secondary {
      background: #f0f0f0;
      color: #333;
    }

    .thank-you-actions .btn-secondary:hover {
      background: #e0e0e0;
    }

    .thank-you-image img {
      max-width: 300px;
      margin-top: 30px;
      border-radius: 10px;
      box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
    }
  </style>
{/block}
