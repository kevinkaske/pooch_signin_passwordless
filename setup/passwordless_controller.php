<?php
//Copy to controllers/passwordless_controller.php, and change passwordlessSend() to suit your app.
//This version sends email with kevinkaske/pooch_mail, but any way of sending it works.
class PasswordlessController extends ApplicationController{
	use PoochPasswordless\PasswordlessActions;
	use PoochMail\SendsMail;

	//Pooch answers anything but POST with 405 before these run
	public $post_only_actions = array('send', 'confirm');

	protected function passwordlessSend(string $email, string $url, int $minutes): void{
		$this->mailer()->send($email, 'Your sign-in link', 'sign_in', array('url' => $url, 'minutes' => $minutes));
	}
}
