<?php

namespace App\Services;

use App\Services\Security\AppleSignInKey;
use App\Services\Identity\WhoAProviderVouchesFor;
use App\Services\Settings\MaskedCredentials;

class SocialLoginService
{
    public function getUpdateData(object $request, object|null $socialLogin, string $service): array
    {
        $credentialArray = [];
        foreach (settingRowList($socialLogin) as $data) {
            if ($data['login_medium'] == $service) {
                $cred = [
                    'login_medium' => $service,
                    'client_id' => $request['client_id'],
                    'client_secret' => $request['client_secret'],
                    'status' => 1,
                    WhoAProviderVouchesFor::APP_CLIENTS => implode("\n", WhoAProviderVouchesFor::listed($request->exists(WhoAProviderVouchesFor::APP_CLIENTS) ? $request[WhoAProviderVouchesFor::APP_CLIENTS] : ($data[WhoAProviderVouchesFor::APP_CLIENTS] ?? null))),
                ];
                // A secret the form showed as a mask is the secret that is kept (G-16).
                $credentialArray[] = app(MaskedCredentials::class)->restore(submitted: $cred, stored: $data);
            } else {
                $credentialArray[] = $data;
            }
        }
        return $credentialArray;
    }

    public function getAppleData(object $request, object|null $appleLogin, string $service): array
    {
        $credentialArray = [];
        if ($request->hasfile('service_file')) {
            $fileName = app(AppleSignInKey::class)->keep(file: $request->file('service_file'));
        }
        foreach (settingRowList($appleLogin) as $data) {
            if ($data['login_medium'] == $service) {
                $cred = [
                    'login_medium' => $service,
                    'client_id' => $request['client_id'],
                    'client_secret' => $request['client_secret'],
                    'status' => 1,
                    'team_id' => $request['team_id'],
                    'key_id' => $request['key_id'],
                    'service_file' => $fileName ?? $data['service_file'],
                    'redirect_url' => $request['redirect_url'],
                ];
                $credentialArray[] = app(MaskedCredentials::class)->restore(submitted: $cred, stored: $data);
            } else {
                $credentialArray[] = $data;
            }
        }

        return $credentialArray;
    }

}
