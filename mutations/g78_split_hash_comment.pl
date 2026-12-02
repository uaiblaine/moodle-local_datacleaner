# A hash comment is not a comment on MySQL.
my $from = q~($mysql && $char === '#')~;
my $to = q~false~;
s/\Q$from\E/$to/s;
