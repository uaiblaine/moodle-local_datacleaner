# The per-environment key is the slug alone.
my $from = q~return self::ENV_KEY_PREFIX . $slug . '_' . substr(sha1($showtext), 0, 16);~;
my $to = q~return self::get_legacy_env_config_key($showtext);~;
s/\Q$from\E/$to/s;
