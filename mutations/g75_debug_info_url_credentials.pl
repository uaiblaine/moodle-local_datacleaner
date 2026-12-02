# The production URL is logged with its user and password.
my $from = q~lib::redact_url(lib::get_original_wwwroot() ?? 'none')~;
my $to = q~(lib::get_original_wwwroot() ?? 'none')~;
s/\Q$from\E/$to/s;
