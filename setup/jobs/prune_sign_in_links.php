<?php
//Deletes old sign-in links. Copy to jobs/prune_sign_in_links.php and run it daily from cron:
//  0 3 * * * cd /var/www/example && vendor/bin/pooch-job prune_sign_in_links
class PruneSignInLinksJob extends ApplicationController{
	function index(){
		$links = new PoochPasswordless\Links($this->db, $this->config);
		echo 'Deleted '.$links->prune()." old sign-in links.\n";
	}
}
