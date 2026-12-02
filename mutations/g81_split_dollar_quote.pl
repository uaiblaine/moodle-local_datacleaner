# Dollar-quoted text is split on its semicolons.
my $from = q~$postgres && $char === '$'~;
my $to = q~false && $char === '$'~;
s/\Q$from\E/$to/s;
