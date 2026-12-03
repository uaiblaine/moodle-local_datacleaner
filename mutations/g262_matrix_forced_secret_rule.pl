# A forced value the shared rule calls secret is shown off production.
my $from = q~
                || secrets::is_secret_setting($plugin, $configname, $value)~;
my $to = q~~;
s/\Q$from\E/$to/s;
