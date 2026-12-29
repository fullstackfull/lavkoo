<?php

namespace App\Providers;

use Exception;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

class MailConfigServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot(): void
    {
        try {
            $emailServices_smtp = getWebConfig(name: 'mail_config');
            if ($emailServices_smtp['status'] == 0) {
                $emailServices_smtp = getWebConfig(name: 'mail_config_sendgrid');
            }
            if ($emailServices_smtp['status'] == 1) {
                $config = array(
                    'driver' => $emailServices_smtp['driver'],
                    'host' => $emailServices_smtp['host'],
                    // The panel lets the port be saved empty and the mailer takes a number or none: an empty word ended whatever sends a letter once it is done, such as points turned into money.
                    'port' => is_numeric($emailServices_smtp['port'] ?? null) ? (int) $emailServices_smtp['port'] : null,
                    'username' => $emailServices_smtp['username'],
                    'password' => $emailServices_smtp['password'],
                    'encryption' => $emailServices_smtp['encryption'],
                    'from' => array('address' => $emailServices_smtp['email_id'], 'name' => $emailServices_smtp['name']),
                    'sendmail' => '/usr/sbin/sendmail -bs',
                    'pretend' => false,
                );
                Config::set('mail', $config);
            }
        } catch (Exception $ex) {

        }
    }
}
