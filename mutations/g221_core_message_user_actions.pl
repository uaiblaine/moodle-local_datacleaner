# The read and deleted marks stay.
my $from = q~        ['message_user_actions', ''],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
