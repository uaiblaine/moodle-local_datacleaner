# Whoever uploaded a file is taken for its owner: the files of kept courses go.
my $from = q~            'files' => ['userid' => 1],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
