<h1>Sign in</h1>
<?php if($view_data['email'] !== null){ ?>
	<p>Sign in as <strong><?php echo h($view_data['email']); ?></strong> on this device?</p>
	<form method="post" action="<?php echo h(appUrl('/auth/confirm/'.$view_data['token'])); ?>">
		<?php echo csrfField(); ?>
		<button type="submit">Sign in</button>
	</form>
<?php }else{ ?>
	<p>This sign-in link has expired or was already used. Links work once, for <?php echo (int)$view_data['minutes']; ?> minutes.</p>
	<p><a href="<?php echo h(appUrl('/auth/login')); ?>">Get a new link</a></p>
<?php } ?>
