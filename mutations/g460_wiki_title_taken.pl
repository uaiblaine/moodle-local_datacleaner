# A second page of one title goes to the guest too, against the unique key.
my $from = q~ AND taken.id IS NULL~;
my $to = q~~;
s/\Q$from\E/$to/s;
