# pw, pwd, passwd and key as a word of a name are not secret.
my $from = q~(?<![a-z])(?:pw|pwd|passwd|key)(?![a-z])|~;
my $to = q~~;
s/\Q$from\E/$to/s;
