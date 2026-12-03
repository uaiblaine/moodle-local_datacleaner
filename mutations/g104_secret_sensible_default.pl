# Core's default list of settings with passwords is dropped, so the site's list replaces it.
my $from = q~(string) self::$sensibledefault . ',' . ~;
my $to = q~~;
s/\Q$from\E/$to/s;
