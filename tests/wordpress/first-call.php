<?php
/** Owned WordPress fixture: verify diagnosis cannot issue a normal call credential. */
wp_set_current_user(1);
$settings = ['account' => 'test-first-call', 'socket' => 'https://signal.example.test', 'token' => 'test-credential-never-return'];
$prior = vwconf_settings();
$checks = 0;
$expect = static function ($ok, $message) use (&$checks) {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
};
$authenticate = static function (array $probe, array $replace = []): array {
    $request = new WP_REST_Request('POST', '/videowhisper-conference/v1/auth');
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode(array_replace($probe['auth'] + ['token' => 'test-credential-never-return'], $replace)));
    return rest_do_request($request)->get_data();
};
try {
    update_option('vwconf_settings', $settings);
    $expect(vwconf_setup_settings() === $settings, 'Valid HTTPS origin recognized');
    foreach (['http://example.test', 'https://user@signal.example.test', 'https://signal.example.test/path', 'https://signal.example.test?x=1'] as $invalid) {
        update_option('vwconf_settings', ['socket' => $invalid] + $settings);
        $expect(vwconf_setup_settings() === null, 'Invalid origin blocks diagnostic');
    }
    update_option('vwconf_settings', $settings);
    $expect(vwconf_setup_probe($settings, 0) === [], 'Only an administrator can issue a probe');
    $probe = vwconf_setup_probe($settings, 1);
    $key = 'vwconf_setup_' . $probe['id'];
    $expect(!str_contains(wp_json_encode($probe), $settings['token']), 'Account token never enters browser data');
    $expect($authenticate($probe, ['token' => 'incorrect']) === ['login' => false], 'Wrong account token does not authenticate the callback');
    $expect(!$authenticate($probe, ['user' => 'Member_1'])['login'], 'Changing diagnostic user is rejected');
    $expect(get_transient($key)['verified'] === false, 'Failed requests cannot mark callback as verified');
    $result = $authenticate($probe);
    $expect($result['login'] === true && $result['conference']['room'] === vwconf_room(0) . '_' . $probe['id'], 'A valid probe is restricted to its diagnostic channel');
    $expect(get_transient($key)['verified'] === true, 'A real callback records success');
    update_option('vwconf_settings', ['socket' => 'https://changed.example.test'] + $settings);
    $expect($authenticate($probe)['login'] === false, 'Server setting changes invalidate old probes');
    update_option('vwconf_settings', $settings);
    delete_transient($key);
    $expect(!$authenticate($probe)['login'], 'Revoked or expired probe cannot authenticate');
    echo "First call: $checks checks passed\n";
} finally {
    update_option('vwconf_settings', $prior);
}
