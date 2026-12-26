<?php
defined('ABSPATH') || exit;

while ($posts->have_posts()) :
    $posts->the_post();
    $categories = array_filter(get_the_category(), static function ($category) use ($topic_ids) {
        return in_array((int) $category->term_id, $topic_ids, true);
    });
    $label = $categories ? reset($categories)->name : $root->name;
    ?>
    <article class="arnomax-blog-card" data-post-id="<?php echo esc_attr(get_the_ID()); ?>">
        <?php arnomax_blog_render_cover(); ?>
        <div>
            <span class="arnomax-blog-category"><?php echo esc_html($label); ?></span>
            <h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
            <p><?php echo esc_html(wp_trim_words(wp_strip_all_tags(get_the_excerpt()), 28)); ?></p>
            <p class="arnomax-blog-meta">
                <time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(arnomax_blog_shamsi_date()); ?></time>
                <span><?php echo esc_html(arnomax_blog_reading_time(get_the_content())); ?></span>
            </p>
        </div>
    </article>
<?php endwhile;
wp_reset_postdata();
