# The course module id mod_lti declares as an lti id is no reference (LD1).
my $from = q~self::MISDECLARED_KEYS[$table->getName()][$fieldname] ?? $key->getRefTable()~;
my $to = q~$key->getRefTable()~;
s/\Q$from\E/$to/s;
