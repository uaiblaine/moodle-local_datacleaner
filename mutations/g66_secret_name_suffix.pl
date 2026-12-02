# pw, pwd and key as the ending of a name are not secret.
my $from = q~|(?:pw|pwd|key)$/i'~;
my $to = q~/i'~;
s/\Q$from\E/$to/s;
