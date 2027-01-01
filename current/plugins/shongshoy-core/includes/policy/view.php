<?php
defined( 'ABSPATH' ) || exit;
list( $ss_policy, $ss_dir, $ss_code ) = apply_filters( 'ss_ed_policy_context', array() );
get_header();
?>
<main class="sj-main ss-policy" lang="<?php echo esc_attr( $ss_code ); ?>" dir="<?php echo esc_attr( $ss_dir ); ?>">
    <article class="sj-article">
        <header class="sj-intro">
            <h1><?php echo esc_html( $ss_policy['title'] ); ?></h1>
            <p><?php echo esc_html( $ss_policy['lead'] ); ?></p>
        </header>
        <nav class="ss-policy-index" aria-label="<?php echo esc_attr( $ss_policy['contents'] ); ?>">
            <?php foreach ( array( 'method' => 'method', 'evidence' => 'evidence', 'correction' => 'report' ) as $ss_anchor => $ss_label ) : ?>
                <a href="#<?php echo esc_attr( $ss_anchor ); ?>"><?php echo esc_html( $ss_policy[ $ss_label ] ); ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="entry-content">
            <?php foreach ( array( 'method' => 'research', 'evidence' => 'evidencetext' ) as $ss_section => $ss_key ) : ?>
                <section id="<?php echo esc_attr( $ss_section ); ?>" tabindex="-1">
                    <h2><?php echo esc_html( $ss_policy[ $ss_section ] ); ?></h2>
                    <p><?php echo esc_html( $ss_policy[ $ss_key ] ); ?></p>
                </section>
            <?php endforeach; ?>
            <section id="correction" tabindex="-1">
                <h2><?php echo esc_html( $ss_policy['report'] ); ?></h2>
                <p><?php echo esc_html( $ss_policy['instructions'] ); ?></p>
                <form hidden data-subject="<?php echo esc_attr( $ss_policy['subject'] ); ?>">
                    <label><?php echo esc_html( $ss_policy['article'] ); ?><input id="article" dir="auto" required maxlength="250"></label>
                    <label><?php echo esc_html( $ss_policy['issue'] ); ?><textarea id="issue" dir="auto" rows="2" required maxlength="380"></textarea></label>
                    <label><?php echo esc_html( $ss_policy['source'] ); ?><textarea id="source" dir="auto" rows="3" required maxlength="480"></textarea></label>
                    <button type="submit"><?php echo esc_html( $ss_policy['open'] ); ?></button>
                </form>
                <p class="ss-policy-note"><?php echo esc_html( $ss_policy['explain'] ); ?> <a href="mailto:info@shongshoy.com" dir="ltr">info@shongshoy.com</a></p>
            </section>
        </div>
    </article>
</main>
<?php get_footer(); ?>
