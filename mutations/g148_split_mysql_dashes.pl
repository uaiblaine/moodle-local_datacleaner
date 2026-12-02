# On MySQL a double dash before a digit opens a comment.
my $from = q~&& (!$mysql || $i + 2 >= $length || $sql[$i + 2] === ' ' || ctype_cntrl($sql[$i + 2]));~;
my $to = q~;~;
s/\Q$from\E/$to/s;
