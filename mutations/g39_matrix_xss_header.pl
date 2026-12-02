# The page turns the browser protection off again.
my $from = q~admin_externalpage_setup('cleaner_environment_matrix');
~;
my $to = q~admin_externalpage_setup('cleaner_environment_matrix');
header('X-XSS-Protection:0');
~;
s/\Q$from\E/$to/s;
