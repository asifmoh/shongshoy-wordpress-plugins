<?php
/**
 * Template Name: Custom Home Page (Shongshoy Premium)
 * Description: A dynamic, custom-built Shongshoy Premium front page without duplicate posts.
 */

get_header(); 

// ডুপ্লিকেট পোস্ট এড়ানোর জন্য একটি গ্লোবাল অ্যারে তৈরি করা হলো
global $shongshoy_displayed_posts;
$shongshoy_displayed_posts = array();
?>

<div id="cm-content" class="cm-content">


	<div class="cm-container">



         <div class="cm-front-page-top-section">


            <div class="cm-slider-area">
				<section class="widget cm-featured-category-slider-widget">
					<div class="cm-featured-category-slider">
						<div class="cm-slider-area-rotate">
                            <?php
                            $slider_args = shongshoy_premium_polylang_query_args( array(
                                'posts_per_page'      => 4,
                                'no_found_rows'       => true,
                                'ignore_sticky_posts' => 1,
						 'cat'                 => shongshoy_premium_polylang_category_id( 'sticky' ),
						 'category_name'       => 'sticky',
						) );
						if ( $slider_args['cat'] ) {
							unset( $slider_args['category_name'] );
						} else {
							unset( $slider_args['cat'] );
						}
                            $slider_query = new WP_Query($slider_args);
                            $slide_count = 0;
                            
                            if ($slider_query->have_posts()) :
                                while ($slider_query->have_posts()) : $slider_query->the_post();
                                    
                                    // পোস্টটি স্ক্রিনে আসার সাথে সাথেই এর ID গ্লোবাল অ্যারেতে সেভ করে নিলাম
                                    $shongshoy_displayed_posts[] = get_the_ID();
                                    
                                    $display_class = ($slide_count == 0) ? 'displayblock' : 'displaynone';
                                    $slider_thumb_attrs = array(
                                        'class'    => 'wp-post-image ss-ext-fi__img',
                                        'decoding' => 'async',
                                    );
                                    if ( 0 === $slide_count ) {
                                        $slider_thumb_attrs['loading']       = 'eager';
                                        $slider_thumb_attrs['fetchpriority'] = 'high';
                                    } else {
                                        $slider_thumb_attrs['loading'] = 'lazy';
                                    }
                            ?>
							<div class="cm-single-slide <?php echo esc_attr($display_class); ?>">
								<a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>">
                                    <span class="ss-ext-fi" style="aspect-ratio:800/445;">
                                        <?php if (has_post_thumbnail()) {
                                            the_post_thumbnail('colormag-featured-image', $slider_thumb_attrs);
                                        } else {
                                            echo '<span class="ss-slider-fallback-media" aria-hidden="true"></span>';
                                        } ?>
                                    </span>
                                </a>
								<div class="cm-slide-content">
									<div class="cm-entry-header-meta">
                                        <div class="cm-post-categories">
                                            <?php the_category(' '); ?>
                                        </div>
                                    </div>		
                                    <h3 class="cm-entry-title">
										<a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>"><?php the_title(); ?></a>
									</h3>
									<div class="cm-below-entry-meta">
                                        <span class="cm-post-date">
                                            <a href="<?php the_permalink(); ?>" rel="bookmark">
                                                <svg class="cm-icon cm-icon--calendar-fill" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M21.1 6.6v1.6c0 .6-.4 1-1 1H3.9c-.6 0-1-.4-1-1V6.6c0-1.5 1.3-2.8 2.8-2.8h1.7V3c0-.6.4-1 1-1s1 .4 1 1v.8h5.2V3c0-.6.4-1 1-1s1 .4 1 1v.8h1.7c1.5 0 2.8 1.3 2.8 2.8zm-1 4.6H3.9c-.6 0-1 .4-1 1v7c0 1.5 1.3 2.8 2.8 2.8h12.6c1.5 0 2.8-1.3 2.8-2.8v-7c0-.6-.4-1-1-1z"></path></svg>
                                                <time class="entry-date published"><?php echo get_the_date(); ?></time>
                                            </a>
                                        </span>
										<span class="cm-author cm-vcard">
											<svg class="cm-icon cm-icon--user" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7 7c0-2.8 2.2-5 5-5s5 2.2 5 5-2.2 5-5 5-5-2.2-5-5zm9 7H8c-2.8 0-5 2.2-5 5v2c0 .6.4 1 1 1h16c.6 0 1-.4 1-1v-2c0-2.8-2.2-5-5-5z"></path></svg>											
                                            <a class="url fn n" href="<?php echo esc_url(get_author_posts_url(get_the_author_meta('ID'))); ?>"><?php echo esc_html(get_the_author()); ?></a>
										</span>
									</div>							
                                </div>
							</div>
                            <?php
                                    $slide_count++;
                                endwhile;
                                wp_reset_postdata();
                            else :
                                ?>
                                <div class="cm-single-slide displayblock ss-slider-empty">
                                    <div class="cm-slide-content">
                                        <h3 class="cm-entry-title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h3>
                                    </div>
                                </div>
                                <?php
                            endif;
                            ?>
						</div>
					</div>
				</section>		
            </div>

            <div class="cm-beside-slider-widget">
				<section class="widget cm-highlighted-posts">
					<div class="cm-posts">
                        <?php
                        $beside_args = shongshoy_premium_polylang_query_args( array(
                            'posts_per_page'      => 4,
                            'no_found_rows'       => true,
					       'cat'                 => shongshoy_premium_polylang_category_id( 'sticky-notes' ),
					       'category_name'       => 'sticky-notes',
                            'post__not_in'        => $shongshoy_displayed_posts, // স্লাইডারে দেখানো পোস্টগুলো এখানে বাদ দেওয়া হলো
                            'ignore_sticky_posts' => 1
                        ) );
						if ( $beside_args['cat'] ) {
							unset( $beside_args['category_name'] );
						} else {
							unset( $beside_args['cat'] );
						}
                        $beside_query = new WP_Query($beside_args);
                        if ($beside_query->have_posts()) :
                            while ($beside_query->have_posts()) : $beside_query->the_post();
                            
                                // এই পোস্টগুলোও অ্যারেতে সেভ করে নিলাম
                                $shongshoy_displayed_posts[] = get_the_ID();
                        ?>
						<div class="cm-post">
							<a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>">
                                <span class="ss-ext-fi" style="aspect-ratio:392/272;">
                                    <?php if (has_post_thumbnail()) {
                                        the_post_thumbnail('colormag-highlighted-post', ['class' => 'wp-post-image ss-ext-fi__img', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(max-width: 768px) 50vw, 25vw']);
                                    } ?>
                                </span>
                            </a>
							<div class="cm-post-content">
								<div class="cm-entry-header-meta">
                                    <div class="cm-post-categories"><?php the_category(' '); ?></div>
                                </div>		
                                <h3 class="cm-entry-title">
									<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
								</h3>
								<div class="cm-below-entry-meta ">
                                    <span class="cm-post-date">
                                        <a href="<?php the_permalink(); ?>">
                                            <svg class="cm-icon cm-icon--calendar-fill" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14"><path d="M21.1 6.6v1.6c0 .6-.4 1-1 1H3.9c-.6 0-1-.4-1-1V6.6c0-1.5 1.3-2.8 2.8-2.8h1.7V3c0-.6.4-1 1-1s1 .4 1 1v.8h5.2V3c0-.6.4-1 1-1s1 .4 1 1v.8h1.7c1.5 0 2.8 1.3 2.8 2.8zm-1 4.6H3.9c-.6 0-1 .4-1 1v7c0 1.5 1.3 2.8 2.8 2.8h12.6c1.5 0 2.8-1.3 2.8-2.8v-7c0-.6-.4-1-1-1z"></path></svg>
                                            <time class="entry-date published"><?php echo get_the_date(); ?></time>
                                        </a>
                                    </span>
									<span class="cm-author cm-vcard">
                                        <svg class="cm-icon cm-icon--user" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14"><path d="M7 7c0-2.8 2.2-5 5-5s5 2.2 5 5-2.2 5-5 5-5-2.2-5-5zm9 7H8c-2.8 0-5 2.2-5 5v2c0 .6.4 1 1 1h16c.6 0 1-.4 1-1v-2c0-2.8-2.2-5-5-5z"></path></svg>
                                        <a class="url fn n" href="<?php echo esc_url(get_author_posts_url(get_the_author_meta('ID'))); ?>"><?php echo esc_html(get_the_author()); ?></a>
                                    </span>
								</div>					
                            </div>
						</div>
                        <?php
                            endwhile;
                            wp_reset_postdata();
                        endif;
                        ?>
					</div>
				</section>		
            </div>
		</div>

        <div class="cm-row">
			<div id="cm-primary" class="cm-primary">
                
                <?php
                // ========================================================
                // ডায়নামিক ক্যাটাগরি ব্লক তৈরির ফাংশন (১টি বড় + ৪টি ছোট পোস্ট)
                // ========================================================
                function shongshoy_cm_block($title, $cat_slug, $post_count = 5) {
                    
                    // গ্লোবাল অ্যারেটি ফাংশনের ভেতরে কল করে নিলাম
                    global $shongshoy_displayed_posts; 
                    
                    $category_id = shongshoy_premium_polylang_category_id( $cat_slug );
                    $args = shongshoy_premium_polylang_query_args( array(
                        'category_name'       => $cat_slug,
						'cat'                 => $category_id,
                        'posts_per_page'      => $post_count,
                        'no_found_rows'       => true,
                        'ignore_sticky_posts' => 1,
                        'post__not_in'        => $shongshoy_displayed_posts // আগের দেখানো সব পোস্টগুলো এখানে বাদ পড়বে
                    ) );
					if ( $category_id ) {
						unset( $args['category_name'] );
					} else {
						unset( $args['cat'] );
					}
                    $query = new WP_Query($args);
                    
                    if ($query->have_posts()) :
                        echo '<section class="widget cm-featured-posts cm-featured-posts--style-1">';
                        echo '<h3 class="cm-widget-title"><span>' . esc_html($title) . '</span></h3>';
                        
                        $count = 0;
                        while ($query->have_posts()) : $query->the_post();
                            
                            // নতুন আসা পোস্টের ID-ও অ্যারেতে সেভ করে নিলাম, যাতে এর পরের ব্লকেও এটি না আসে
                            $shongshoy_displayed_posts[] = get_the_ID();

                            if ($count == 0) {
                                // প্রথম পোস্টটি বড় আকারে দেখাবে
                                ?>
                                <div class="cm-first-post">
                                    <div class="cm-post">
                                        <a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>">
                                            <span class="ss-ext-fi" style="aspect-ratio:390/205;">
                                                <?php if (has_post_thumbnail()) { 
                                                    the_post_thumbnail('colormag-featured-post-medium', ['class' => 'wp-post-image ss-ext-fi__img', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(max-width: 768px) 100vw, 50vw']); 
                                                } ?>
                                            </span>
                                        </a>
                                        <div class="cm-post-content">
                                            <div class="cm-entry-header-meta">
                                                <div class="cm-post-categories"><?php the_category(' '); ?></div>
                                            </div>		
                                            <h3 class="cm-entry-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                                            <div class="cm-below-entry-meta">
                                                <span class="cm-post-date"><a href="<?php the_permalink(); ?>"><time class="entry-date published"><?php echo get_the_date(); ?></time></a></span>
                                                <span class="cm-author cm-vcard"><a class="url fn n" href="<?php echo esc_url(get_author_posts_url(get_the_author_meta('ID'))); ?>"><?php echo esc_html(get_the_author()); ?></a></span>
                                            </div>
                                            <div class="cm-entry-summary"><p><?php echo wp_trim_words(get_the_excerpt(), 30); ?></p></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="cm-posts"> <?php
                            } else {
                                // বাকি ৪টি পোস্ট ছোট আকারে দেখাবে
                                ?>
                                <div class="cm-post">
                                    <a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>">
                                        <?php if (has_post_thumbnail()) { 
                                            the_post_thumbnail('colormag-featured-post-small', ['class' => 'attachment-colormag-featured-post-small size-colormag-featured-post-small wp-post-image', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(max-width: 480px) 100px, 180px']); 
                                        } ?>
                                    </a>
                                    <div class="cm-post-content">
                                        <div class="cm-entry-header-meta"><div class="cm-post-categories"><?php the_category(' '); ?></div></div>		
                                        <h3 class="cm-entry-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                                        <div class="cm-below-entry-meta">
                                            <span class="cm-post-date"><a href="<?php the_permalink(); ?>"><time class="entry-date published"><?php echo get_the_date(); ?></time></a></span>
                                            <span class="cm-author cm-vcard"><a class="url fn n" href="<?php echo esc_url(get_author_posts_url(get_the_author_meta('ID'))); ?>"><?php echo esc_html(get_the_author()); ?></a></span>
                                        </div>
                                    </div>
                                </div>
                                <?php
                            }
                            $count++;
                        endwhile;
                        echo '</div>'; // ছোট পোস্টের কন্টেইনার শেষ (.cm-posts)
                        echo '</section>';
                        wp_reset_postdata();
                    endif;
                }

                // ========================================================
                // এখানে আপনার পছন্দমতো ক্যাটাগরির নাম ও স্লাগ (slug) দিন
                // ========================================================
                
                shongshoy_cm_block( shongshoy_premium_polylang_string( 'homepage_editorial_title', 'সম্পাদকের নির্বাচন' ), 'editorial', 5);
                shongshoy_cm_block( shongshoy_premium_polylang_string( 'homepage_science_title', 'বিজ্ঞান বিষয়ক প্রবন্ধ' ), 'science', 5);
                shongshoy_cm_block( shongshoy_premium_polylang_string( 'homepage_feminism_title', 'নারীবাদ বিষয়ক প্রবন্ধ' ), 'feminism', 5);
                shongshoy_cm_block( shongshoy_premium_polylang_string( 'homepage_history_title', 'ইতিহাস ও দর্শন' ), 'history', 5);
                shongshoy_cm_block( shongshoy_premium_polylang_string( 'homepage_religion_title', 'ধর্ম ও রাজনীতি' ), 'religion', 5);
                
                ?>

			</div> <?php get_sidebar(); ?>

		</div> </div> </div> <?php get_footer(); ?>
