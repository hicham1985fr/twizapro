
<section class="brands">
	<div class="container">		
		<div class="products-section-title">
            <div id="unique-maker-section">
    <center>
        <div style="margin-bottom: 10px;">
            <h2 class="title">Témoignages</h2>
            <span class="sub-title">Découvrez les expériences authentiques de nos artisans et leur succès sur notre marketplace !</span>
        </div>
    </center>
    <br>
    <div class="flip-container">
    {foreach from=$cards item=card}
        <div>
            <div class="flip-card">
                <div class="card-front" style="background-image: url('{$module_dir}/views/img/{$card.img}');"></div>
                <div class="card-back">
                    <div><img src="https://twiza.shop/themes/PRS01001/assets/img/megnor/review.svg" /></div>
                    
                    <p>{$card.text}</p>
                </div>
            </div>
          <center>
    <button class="shop-button" onclick="window.location.href='{$card.link}'">voir store</button>
</center>

        </div> 
    {/foreach}
    </div>
        </div>
       </div>
	</div>
</section>
<style>

#unique-maker-section .flip-container {
    display: flex;
    justify-content: space-around;
    flex-wrap: wrap;
    perspective: 1000px;
}

#unique-maker-section .flip-card {
    border: 2px solid #7f4831;
    border-radius: 30px 0px 30px 0px;
    width: 300px;
    height: 300px;
    position: relative;
    transform-style: preserve-3d;
    transition: transform 0.6s;
    margin-bottom: 20px;
}

#unique-maker-section .flip-card:hover {
    transform: rotateY(180deg);
}

#unique-maker-section .card-front, 
#unique-maker-section .card-back {
    position: absolute;
    width: 100%;
    height: 100%;
    backface-visibility: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 30px 0px 30px 0px;
}

#unique-maker-section .card-front {
    background-size: cover;
    background-position: center;
}

#unique-maker-section .card-back {
    flex-direction: column;
    background-color: #f8f8f8;
    transform: rotateY(180deg);
    padding: 20px;
    text-align: center;
    border-radius: 0px 30px 0px 30px;
}

#unique-maker-section .card-back img {
    max-width: 50px;
    margin-bottom: 10px;
}

#unique-maker-section .card-back p {
    font-size: 15px;
    color: #333;
    margin: 0;
    line-height: 1.5;
}

#unique-maker-section .shop-button {
    margin-top: 20px;
    background-color: transparent;
    border: 2px solid #9F5E3B;
    color: #9F5E3B;
    padding: 10px 20px;
    font-size: 16px;
    border-radius: 0px 20px 0px 20px;
    cursor: pointer;
    transition: all 0.3s ease;
}

#unique-maker-section .shop-button:hover {
    background-color: #9F5E3B;
    color: white;
}

</style>
