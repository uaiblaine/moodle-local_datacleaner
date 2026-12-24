# The text of a removed user's posts stays.
my $from = q~['subject' => '', 'message' => '', 'messageformat' => FORMAT_PLAIN, 'deleted' => 1]~;
my $to = q~['deleted' => 1]~;
s/\Q$from\E/$to/s;
