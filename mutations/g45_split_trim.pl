# List items keep their spaces and carriage returns.
my $from = q~array_map('trim', $items)~;
my $to = q~$items~;
s/\Q$from\E/$to/s;
