# Key followed by digits (googlemapkey3) and plural keys are not secret names.
my $from = q~|keys?\d+$|keys(?![a-z])'~;
my $to = q~'~;
s/\Q$from\E/$to/s;
