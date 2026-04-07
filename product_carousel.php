<?php
/**
 * Fichima Medical — includes/product_carousel.php
 *
 * Renders the image carousel markup for a product card.
 *
 * @param array  $product   Row from products table (must have image_url + gallery)
 * @param string $fallback  Path to default image
 */
function renderProductCarousel(array $product, string $fallback = 'assets/images/products/default.jpg'): void
{
    /* Build the full list of images.
       Priority: gallery rows first (sorted by is_primary DESC, sort_order ASC).
       If no gallery rows, fall back to products.image_url.
       If that's also empty, use the fallback image.             */
    $gallery = $product['gallery'] ?? [];

    if (!empty($gallery)) {
        $images = array_map(fn($g) => [
            'url' => htmlspecialchars($g['image_url']),
            'alt' => htmlspecialchars($g['alt_text'] ?: $product['name']),
        ], $gallery);
    } elseif (!empty($product['image_url'])) {
        $images = [[
            'url' => htmlspecialchars($product['image_url']),
            'alt' => htmlspecialchars($product['name']),
        ]];
    } else {
        $images = [[
            'url' => $fallback,
            'alt' => htmlspecialchars($product['name']),
        ]];
    }

    $single = count($images) === 1;
    ?>
    <div class="card-carousel product-card__img-wrap" data-carousel>

      <!-- Slides -->
      <div class="card-carousel__track">
        <?php foreach ($images as $img): ?>
          <div class="card-carousel__slide">
            <img src="<?= $img['url'] ?>"
                 alt="<?= $img['alt'] ?>"
                 loading="lazy"
                 onerror="this.onerror=null;this.src='<?= $fallback ?>'" />
          </div>
        <?php endforeach; ?>
      </div>

      <?php if (!$single): ?>
        <!-- Prev / Next -->
        <button class="card-carousel__btn card-carousel__btn--prev"
                aria-label="Previous image" type="button">
          <i class="fa-solid fa-chevron-left"></i>
        </button>
        <button class="card-carousel__btn card-carousel__btn--next"
                aria-label="Next image" type="button">
          <i class="fa-solid fa-chevron-right"></i>
        </button>

        <!-- Dot indicators -->
        <div class="card-carousel__dots">
          <?php foreach ($images as $i => $img): ?>
            <button class="card-carousel__dot <?= $i === 0 ? 'active' : '' ?>"
                    aria-label="Image <?= $i + 1 ?>" type="button"></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    </div>
    <?php
}