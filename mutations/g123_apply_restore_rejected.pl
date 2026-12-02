# A value the admin setting rejects stays stored.
my $from = q~            if ($previous === false) {
                unset_config($config->config, $config->plugin);
            } else {
                set_config($config->config, $previous, $config->plugin);
            }~;
my $to = q~~;
s/\Q$from\E/$to/s;
