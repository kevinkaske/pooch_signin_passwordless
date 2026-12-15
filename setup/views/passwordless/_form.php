<?php //Shown on the sign-in page, and by views/passwordless/start.php ?>
<form method="post" action="<?php echo h(appUrl('/passwordless/send')); ?>">
	<?php echo csrfField(); ?>
	<label for="passwordless-email">Email</label>
	<input id="passwordless-email" type="email" name="email" value="<?php echo h($view_data['email'] ?? ''); ?>" autocomplete="email" required>
	<button type="submit"><?php echo !empty($view_data['sent']) ? 'Send another link' : 'Email me a sign-in link'; ?></button>
</form>
