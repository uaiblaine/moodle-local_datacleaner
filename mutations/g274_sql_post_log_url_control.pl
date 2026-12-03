# A control character of the environment's URL reaches the verbose line.
my $from = q~'/[\x00-\x1F\x7F]/',
                        ' ',
                        \local_datacleaner~;
my $to = q~'/x^/',
                        ' ',
                        \local_datacleaner~;
s/\Q$from\E/$to/s;
