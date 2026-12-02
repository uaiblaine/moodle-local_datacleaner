# A change of the stored URL is not logged.
my $from = q~        add_to_config_log('original_wwwroot', $old, $new, null);~;
my $to = q~~;
s/\Q$from\E/$to/s;
