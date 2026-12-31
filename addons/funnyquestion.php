<?php

if (!defined('PUN')) {
    exit;
}

class addon_funnyquestion extends flux_addon
{

    public function __construct()
    {
        global $funnyquestion_disabled, $funnyquestion_hash, $funny_questions, $funnyquestion_timeout, $funnyquestion_remember, $funnyquestion_wait, $pun_user, $lang_funnyquestion, $cookie_seed;

        !isset($funnyquestion_disabled) && $funnyquestion_disabled = false;
        // The secret must not be guessable, otherwise bots can sign their own questions and cookies
        empty($funnyquestion_hash) && $funnyquestion_hash = $cookie_seed . '_funnyquestion';
        // Without questions in config.php a new one is generated for every form
        !isset($funny_questions) && $funny_questions = array();
        !isset($funnyquestion_timeout) && $funnyquestion_timeout = 3600;
        !isset($funnyquestion_remember) && $funnyquestion_remember = 3600 * 24;
        !isset($funnyquestion_wait) && $funnyquestion_wait = 2;

        if (file_exists(PUN_ROOT . 'lang/' . $pun_user['language'] . '/funnyquestion.php')) {
            require PUN_ROOT . 'lang/' . $pun_user['language'] . '/funnyquestion.php';
        } else {
            require PUN_ROOT . 'lang/Ukrainian/funnyquestion.php';
        }
    }

    /**
     * @param flux_addon_manager $manager
     */
    public function register($manager)
    {
        $manager->bind('register_before_submit', array($this, 'print_funnyquestion_register'));
        $manager->bind('register_before_submit', array($this, 'print_trap'));
        $manager->bind('register_before_validation', array($this, 'set_error_on_trap'));
        $manager->bind('quickpost_before_submit', array($this, 'print_funnyquestion'));
        $manager->bind('post_before_submit', array($this, 'print_funnyquestion'));
        $manager->bind('register_before_validation', array($this, 'set_error_on_check_funnyquestion_register'));
        $manager->bind('post_before_validation', array($this, 'set_error_on_check_funnyquestion'));
    }

    public function print_funnyquestion()
    {
        echo $this->get_funnyquestion(true);
    }

    public function set_error_on_check_funnyquestion()
    {
        global $errors, $lang_funnyquestion;
        $this->check_funnyquestion(true) || $errors[] = $lang_funnyquestion['wrong-answer'];
    }

    // Every registration needs its own answer, an earlier one is not remembered

    public function print_funnyquestion_register()
    {
        echo $this->get_funnyquestion(false);
    }

    public function set_error_on_check_funnyquestion_register()
    {
        global $errors, $lang_funnyquestion;
        $this->check_funnyquestion(false) || $errors[] = $lang_funnyquestion['wrong-answer'];
    }

    // People don't see this field, bots that fill in every field do

    public function print_trap()
    {
        global $lang_funnyquestion;

        echo '<div style="position: absolute; left: -9999px" aria-hidden="true">
			<label>' . $lang_funnyquestion['trap-label'] . ' <input type="text" name="contact_page" value="" tabindex="-1" autocomplete="off" /></label>
		</div>';
    }

    public function set_error_on_trap()
    {
        global $errors, $lang_funnyquestion;
        empty($_POST['contact_page']) || $errors[] = $lang_funnyquestion['trap-error'];
    }

    /**
     * @param string $answer
     * @return string
     */
    private function normalize_funnyanswer($answer)
    {
        return preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($answer, 'UTF-8'));
    }

    /**
     * @param string $purpose
     * @param string $time
     * @param string $answer
     * @return string
     */
    private function sign($purpose, $time, $answer = '')
    {
        global $funnyquestion_hash;

        return hash_hmac('sha256', $purpose . '|' . $time . '|' . get_remote_address() . '|' . $answer, $funnyquestion_hash);
    }

    /**
     * @return array the question as HTML and the list of accepted answers
     */
    private function pick_question()
    {
        global $funny_questions, $lang_funnyquestion;

        if (!empty($funny_questions)) {
            $question = array_rand($funny_questions);

            return array($question, (array) $funny_questions[$question]);
        }

        $alphabet = 'abcdefghijklmnopqrstuvwxyz';
        $word = '';
        for ($i = 0; $i < 6; $i++) {
            $word .= $alphabet[random_int(0, 25)];
        }
        $command = 'echo "' . $word . '" | tr "' . strrev($alphabet) . '" "' . $alphabet . '"';

        return array($lang_funnyquestion['command-question'] . ' <code>' . pun_htmlspecialchars($command) . '</code>',
            array(strtr($word, strrev($alphabet), $alphabet)));
    }

    private function set_funnycookie()
    {
        global $funnyquestion_remember;

        $time = time();
        forum_setcookie('funnyquestion_hash', $this->sign('cookie', $time), $time + $funnyquestion_remember);
        forum_setcookie('funnyquestion_time', $time, $time + $funnyquestion_remember);
    }

    /**
     * @return bool
     */
    private function has_funnycookie()
    {
        global $funnyquestion_remember;

        $time = isset($_COOKIE['funnyquestion_time']) ? $_COOKIE['funnyquestion_time'] : '';
        $hash = isset($_COOKIE['funnyquestion_hash']) ? $_COOKIE['funnyquestion_hash'] : '';

        return is_string($time) && is_string($hash) && ctype_digit($time)
            && time() - $funnyquestion_remember <= (int) $time
            && hash_equals($this->sign('cookie', $time), $hash);
    }

    /**
     * @param bool $remember
     * @return bool
     */
    private function is_skipped($remember)
    {
        global $funnyquestion_disabled, $pun_user;

        return $funnyquestion_disabled || !$pun_user['is_guest'] || ($remember && $this->has_funnycookie());
    }

    /**
     * @param bool $remember
     * @return string
     */
    private function get_funnyquestion($remember)
    {
        global $lang_funnyquestion, $lang_common;

        if ($this->is_skipped($remember)) {
            return '';
        }

        $time = time();
        list($question, $answers) = $this->pick_question();

        // Only the signatures of the accepted answers are sent, so the form reveals neither the answer nor a way to change it
        $hashes = array();
        foreach ($answers as $answer) {
            $hashes[] = $this->sign('answer', $time, $this->normalize_funnyanswer($answer));
        }

        return '<div class="inform">
			<fieldset>
				<legend>' . $lang_funnyquestion['question-label'] . '</legend>
				<div class="infldset">
					<input type="hidden" name="funnyquestion_time" value="' . $time . '" />
					<input type="hidden" name="funnyquestion_hash" value="' . implode(',', $hashes) . '" />
					<label class="required">
						<strong>' . $question . ' <span>' . $lang_common['Required'] . '</span></strong><br />
						<input type="text" name="funny_answer" value="" size="50" autocomplete="off" /><br />
					</label>
				</div>
			</fieldset>
		</div>';
    }

    /**
     * @param bool $remember
     * @return bool
     */
    private function check_funnyquestion($remember)
    {
        global $funnyquestion_timeout, $funnyquestion_wait;

        if ($this->is_skipped($remember)) {
            return true;
        }

        foreach (array('funnyquestion_time', 'funnyquestion_hash', 'funny_answer') as $field) {
            if (empty($_POST[$field]) || !is_string($_POST[$field])) {
                return false;
            }
        }

        $time = $_POST['funnyquestion_time'];
        if (!ctype_digit($time)) {
            return false;
        }

        $age = time() - (int) $time;
        if ($age > $funnyquestion_timeout || $age < $funnyquestion_wait) {
            return false;
        }

        $answer = $this->normalize_funnyanswer($_POST['funny_answer']);
        if ($answer === null || $answer === '') {
            return false;
        }

        $expected = $this->sign('answer', $time, $answer);
        foreach (explode(',', $_POST['funnyquestion_hash']) as $hash) {
            if (hash_equals($expected, $hash)) {
                $remember && $this->set_funnycookie();
                return true;
            }
        }

        return false;
    }
}
