<?php

class addon_recaptcha extends flux_addon
{
	function register($manager)
	{
		global $pun_user;

		if (!$this->is_configured()) return;

		$this->get_language();

		if ($this->enabled_location('register'))
		{
			$manager->bind('register_after_validation', array($this, 'hook_after_validation'));
			$manager->bind('register_before_submit', array($this, 'hook_before_submit'));
		}

		if ($this->enabled_location('login'))
		{
			$manager->bind('login_after_validation', array($this, 'hook_after_validation'));
			$manager->bind('login_before_submit', array($this, 'hook_before_submit'));
		}

		if ($this->enabled_location('guestpost') && $pun_user['is_guest'])
		{
			$manager->bind('post_after_validation', array($this, 'hook_after_validation'));
			$manager->bind('post_before_submit', array($this, 'hook_before_submit'));
			$manager->bind('quickpost_before_submit', array($this, 'hook_before_submit'));
		}
	}

	function is_configured()
	{
		global $pun_config;

		return !empty($pun_config['recaptcha_enabled']) && !empty($pun_config['recaptcha_site_key']) && !empty($pun_config['recaptcha_secret_key']);
	}

	function enabled_location($page)
	{
		global $pun_config;

		return !empty($pun_config['recaptcha_location_'.$page]);
	}

	function get_language()
	{
		global $pun_user;

		if (file_exists(PUN_ROOT.'lang/'.$pun_user['language'].'/recaptcha_addon.php'))
			require PUN_ROOT.'lang/'.$pun_user['language'].'/recaptcha_addon.php';
		else
			require PUN_ROOT.'lang/English/recaptcha_addon.php';
	}

	function hook_after_validation()
	{
		global $errors, $lang_recaptcha;

		if (empty($errors) && !$this->verify_user_response())
		{
			$errors[] = $lang_recaptcha['Error'];
		}
	}

	function hook_before_submit()
	{
		global $pun_config, $lang_recaptcha;

		$site_key = $pun_config['recaptcha_site_key'];

		?>
        <div class="inform">
            <fieldset>
                <legend><?= $lang_recaptcha['Human']; ?></legend>
                <div class="infldset">
                    <p><?= $lang_recaptcha['Prove']; ?></p>
                    <script src="https://www.google.com/recaptcha/api.js"></script>
                    <div class="g-recaptcha" data-sitekey="<?php echo pun_htmlspecialchars($site_key) ?>"></div>
                </div>
            </fieldset>
        </div>
		<?php
	}

	function verify_user_response()
	{
		global $pun_config;

		if (empty($_POST['g-recaptcha-response']) || !is_string($_POST['g-recaptcha-response'])) return false;

		// Encoded, so that the visitor's value can't add or replace parameters of the request
		$response = $this->send_request('https://www.google.com/recaptcha/api/siteverify', http_build_query(array(
			'secret'	=> $pun_config['recaptcha_secret_key'],
			'response'	=> $_POST['g-recaptcha-response'],
			'remoteip'	=> get_remote_address(),
		), '', '&'));

		$result = json_decode((string) $response, true);

		return is_array($result) && isset($result['success']) && $result['success'] === true;
	}

	function send_request($url, $data)
	{
		if (function_exists('curl_init'))
			return $this->send_curl_request($url, $data);
		else
			return $this->get_remote_file($url, $data);
	}

	function send_curl_request($url, $data)
	{
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
		curl_setopt($ch, CURLOPT_TIMEOUT, 10);
		$response = curl_exec($ch);

		if ($response === false)
			error_log('reCAPTCHA request failed: '.curl_error($ch));

		return $response;
	}

	function get_remote_file($url, $data)
	{
		global $lang_recaptcha;

		$response = file_get_contents($url, false, stream_context_create(array('http' => array(
			'method'	=> 'POST',
			'header'	=> 'Content-Type: application/x-www-form-urlencoded',
			'content'	=> $data,
			'timeout'	=> 10,
		))));

		if ($response === false)
			throw new Exception($lang_recaptcha['API error']);

		return $response;
	}
}
