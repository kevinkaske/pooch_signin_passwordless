<h1>Sign in</h1>
<?php if($view_data['sent']){ ?>
	<p>Open the link in the email to finish signing in. It can take a minute to arrive.</p>
	<p>No email? Check your spam folder, or send another below.</p>
<?php }else{ ?>
	<p>Enter your email and we'll send you a link to sign in. No password needed.</p>
<?php } ?>
<form method="post" action="<?php echo h(appUrl('/auth/send')); ?>">
	<?php echo csrfField(); ?>
	<label for="email">Email</label>
	<input id="email" type="email" name="email" value="<?php echo h($view_data['email']); ?>" autocomplete="email" required>
	<button type="submit"><?php echo $view_data['sent'] ? 'Send another link' : 'Email me a sign-in link'; ?></button>
</form>
