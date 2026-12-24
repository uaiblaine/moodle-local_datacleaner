# A removed teacher's reference assessment of an example goes as if it were practice.
my $from = q~{$gonereviewer} AND weight = 0 AND~;
my $to = q~{$gonereviewer} AND~;
s/\Q$from\E/$to/s;
