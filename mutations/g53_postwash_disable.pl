# The task never disables itself.
my $from = q~            $this->disable();~;
my $to = q~~;
s/\Q$from\E/$to/s;
