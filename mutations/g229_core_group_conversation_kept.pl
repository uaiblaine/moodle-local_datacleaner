# A group's conversation goes with the individual ones.
my $from = q~        ['message_conversations', "COALESCE(component, '') = ''"],~;
my $to = q~        ['message_conversations', ''],~;
s/\Q$from\E/$to/s;
