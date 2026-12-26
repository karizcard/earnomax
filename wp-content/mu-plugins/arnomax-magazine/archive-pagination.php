<?php
defined('ABSPATH') || exit;

if ($last_page < 2) {
    return;
}

$pages = array_unique(array_merge([1], range(max(1, $magazine_page - 1), min($last_page, $magazine_page + 1)), [$last_page]));
?>
<?php if ($magazine_page > 1) : ?>
    <a class="arnomax-blog-page-step" href="<?php echo esc_url($page_url($magazine_page - 1)); ?>" rel="prev" aria-label="صفحهٔ قبل">قبلی</a>
<?php endif; ?>
<ul>
    <?php
    $previous = 0;
    foreach ($pages as $item) :
        if ($item > $previous + 1) :
            ?><li class="arnomax-blog-page-gap" aria-hidden="true">…</li><?php
        endif;
        $previous = $item;
        $label = $number($item);
        ?>
        <li>
            <?php if ($item === $magazine_page) : ?>
                <span aria-current="page" aria-label="<?php echo esc_attr('صفحهٔ ' . $label); ?>"><?php echo esc_html($label); ?></span>
            <?php else : ?>
                <a aria-label="<?php echo esc_attr('صفحهٔ ' . $label); ?>"
                   href="<?php echo esc_url($page_url($item)); ?>"><?php echo esc_html($label); ?></a>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<?php if ($magazine_page < $last_page) : ?>
    <a class="arnomax-blog-page-step" href="<?php echo esc_url($page_url($magazine_page + 1)); ?>" rel="next" aria-label="صفحهٔ بعد">بعدی</a>
<?php endif; ?>
