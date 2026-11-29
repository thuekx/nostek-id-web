<?php
/**
 * Title: Galeri polaroid (klik untuk perbesar)
 * Slug: nostek/el-gallery
 * Categories: nostek-elements
 * Keywords: galeri, gallery, foto, polaroid, lightbox, perbesar
 * Description: Galeri foto berbingkai polaroid. Klik foto untuk memperbesar, panah kiri/kanan untuk foto berikutnya. Pilih Galeri lalu "Add" untuk menambah foto.
 */
$nostek_img = get_theme_file_uri( 'assets/img/brand/' );
?>
<!-- wp:gallery {"linkTo":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-gallery has-nested-images columns-default is-cropped is-style-polaroid"><!-- wp:image {"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="<?php echo esc_url( $nostek_img . 'hero-wide.webp' ); ?>" alt="Ruang server bergaya retro"/><figcaption class="wp-element-caption">Ruang server</figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="<?php echo esc_url( $nostek_img . 'hero-portrait.webp' ); ?>" alt="Meja kerja teknisi"/><figcaption class="wp-element-caption">Meja kerja</figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="<?php echo esc_url( $nostek_img . 'hero-wide.webp' ); ?>" alt="Rak perangkat jaringan"/><figcaption class="wp-element-caption">Rak jaringan</figcaption></figure>
<!-- /wp:image --><figcaption class="blocks-gallery-caption wp-element-caption">Klik foto untuk memperbesar</figcaption></figure>
<!-- /wp:gallery -->
