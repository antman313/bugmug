<?php
/** @var string $logo */
/** @var string $title */
/** @var string $subtitle */
/** @var array  $links */
?>
<div class="bugmug-admin-header">
  <div class="bugmug-header-left">
	<img src="<?php echo esc_url($logo); ?>" alt="BugMug" class="bugmug-logo" onerror="this.style.display='none'">
	<div class="bugmug-title">
	  <h1><?php echo esc_html($title); ?></h1>
	  <p><?php echo esc_html($subtitle); ?></p>
	</div>
  </div>
  <div class="bugmug-header-actions">
	<?php foreach ($links as $lnk): ?>
	  <a href="<?php echo esc_url($lnk['href']); ?>"
		 class="button <?php echo esc_attr($lnk['class'] ?? ''); ?>">
		<?php echo esc_html($lnk['label']); ?>
	  </a>
	<?php endforeach; ?>
  </div>
</div>
