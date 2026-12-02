# The pool keeps the values of the retained rows.
my $from = q~if ($this->restrictvaluestoids && !empty($this->changeonlyids)) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
