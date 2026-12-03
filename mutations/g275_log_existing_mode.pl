# An existing clean.log keeps a mode with bits outside the wanted one.
my $from = q%if ($created || (fileperms($file) & 0777 & ~$wanted) !== 0) {%;
my $to = q%if ($created) {%;
s/\Q$from\E/$to/s;
