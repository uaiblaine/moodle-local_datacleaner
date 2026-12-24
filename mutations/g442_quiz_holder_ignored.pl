# The owner of the quiz attempt is not asked.
my $from = q~quiza.uniqueid = quba.id~;
my $to = q~quiza.uniqueid = -1~;
s/\Q$from\E/$to/s;
