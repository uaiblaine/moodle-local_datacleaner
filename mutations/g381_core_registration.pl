# The site's registration stays (LD3).
my $from = q~        ['registration_hubs', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
