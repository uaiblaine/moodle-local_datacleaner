# The workshop submissions that stay name a user who does not exist: core leaves them out.
my $from = q~        self::give_to_guest('workshop_submissions', 'authorid');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
