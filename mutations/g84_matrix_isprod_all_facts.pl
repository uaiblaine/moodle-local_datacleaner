# The production column reads only the data cleaner URL.
my $from = q~$isprod = lib::is_production_site();~;
my $to = q~$isprod = lib::is_original_wwwroot();~;
s/\Q$from\E/$to/s;
