# The conversation actions stay.
my $from = q~        ['message_conversation_actions', ''],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
