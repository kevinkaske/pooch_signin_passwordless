<?php
//Copy to controllers/auth_controller.php, and change both methods to suit your users table.
//This version sends email with kevinkaske/pooch_mail, but any way of sending it works.
class AuthController extends ApplicationController{
	use PoochPasswordless\PasswordlessActions;
	use PoochMail\SendsMail;

	//Pooch answers anything but POST with 405 before these run
	public $post_only_actions = array('send', 'confirm', 'logout');

	protected function passwordlessSend(string $email, string $url, int $minutes): void{
		$this->mailer()->send($email, 'Your sign-in link', 'sign_in', array('url' => $url, 'minutes' => $minutes));
	}

	protected function passwordlessUser(string $email): ?int{
		//A unique index on users.email stops two sign-ins at once from making two users
		$now = gmdate('Y-m-d H:i:s');
		$this->db->rawQuery('INSERT IGNORE INTO users (email, created_at) VALUES (?, ?)', array($email, $now));
		$this->db->where('email', $email);
		return (int)$this->db->getValue('users', 'id');
	}
}
