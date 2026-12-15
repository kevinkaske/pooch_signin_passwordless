<h1><?php echo $view_data['adding'] ? 'Add email sign-in' : 'Sign in by email'; ?></h1>
<?php if($view_data['sent']){ ?>
	<p>Open the link in the email to finish. It can take a minute to arrive.</p>
	<p>No email? Check your spam folder, or send another below.</p>
<?php }else{ ?>
	<p>Enter your email and we'll send you a link. No password needed.</p>
<?php } ?>
<?php includePartial('passwordless/_form'); ?>
