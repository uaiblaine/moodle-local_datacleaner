# A step anybody took makes the attempt theirs, whatever the component.
my $from = q~(step.sequencenumber = 0{$any})~;
my $to = q~1 = 1~;
s/\Q$from\E/$to/s;
