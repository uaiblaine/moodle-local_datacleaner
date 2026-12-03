# The entities s() wrote are escaped again, so an apostrophe shows as &#35;039;.
my $from = q~'/&(?:#[0-9]+|[A-Za-z]+);|[~;
my $to = q~'/[~;
s/\Q$from\E/$to/s;
