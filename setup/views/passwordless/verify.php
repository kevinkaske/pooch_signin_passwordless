<h1><?php echo $view_data['adding'] ? 'Add email sign-in' : 'Sign in'; ?></h1>
<?php if($view_data['email'] !== null){ ?>
	<?php if($view_data['adding']){ ?>
		<p>Let <strong><?php echo h($view_data['email']); ?></strong> sign in to your account?</p>
	<?php }else{ ?>
		<p>Sign in as <strong><?php echo h($view_data['email']); ?></strong> on this device?</p>
	<?php } ?>
	<form method="post" action="<?php echo h($view_data['confirm_url']); ?>">
		<?php echo csrfField(); ?>
		<button type="submit"><?php echo $view_data['adding'] ? 'Add' : 'Sign in'; ?></button>
	</form>
<?php }else{ ?>
	<p>This sign-in link has expired or was already used. Links work once, for up to <?php echo (int)$view_data['minutes']; ?> minutes.</p>
	<p><a href="<?php echo h(appUrl('/passwordless/start')); ?>">Get a new link</a></p>
<?php } ?>
