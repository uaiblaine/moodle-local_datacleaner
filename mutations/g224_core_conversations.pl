# The individual conversations stay.
my $from = q~        ['message_conversations', "COALESCE(component, '') = ''"],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
