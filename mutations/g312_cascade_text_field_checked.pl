# A field that is not an integer is taken for a candidate reference.
my $from = q~                if ($field->getType() != XMLDB_TYPE_INTEGER) {~;
my $to = q~                if (false) {~;
s/\Q$from\E/$to/s;
