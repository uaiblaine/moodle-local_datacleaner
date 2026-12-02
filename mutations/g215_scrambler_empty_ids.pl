# An empty list of ids builds an empty IN list.
my $from = q~        if ($this->changeonlyids === []) {
            return;
        }
~;
my $to = q~~;
s/\Q$from\E/$to/s;
