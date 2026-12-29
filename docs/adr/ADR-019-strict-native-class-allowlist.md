# ADR-019: Require a Restrictive Native Serialization Class Allowlist

**Status:** Accepted on 2026-12-27; in force since 7.0.0.

Specification 4.10.3 §23.4 prohibits the default which admits every class
when native deserialization is unavoidable. ADR-009 already guarantees
that the two package envelopes are included in restrictive lists, but the
original native serializer still accepted `true` and defaulted to it.

The smallest correction is to remove the boolean input entirely. The
constructor now accepts a list of application classes, empty by default;
only the two cache envelopes are implicitly included. Scalar and array
payloads remain compatible. Application object payloads require explicit
configuration.

A payload that holds an object of an unlisted class, at any depth, is refused
as a whole, and so is one whose listed class no longer exists. PHP alone would
put a `__PHP_Incomplete_Class` in its place, which passes for a cached value:
`remember()` never computes it again, and `LayeredCache` copies it to a faster
layer without a class list, where APCu restores the original class. The check
reads the class names in the payload before `unserialize()` runs. A walk over
the decoded value was rejected: it costs more than decoding a large array, and
it does not see the objects inside `SplObjectStorage`.

This is a breaking configuration and default-behavior change. An application
must enumerate the classes it needs. An old entry with an object outside the
list is a miss and is deleted on its first read. No native serialization option
makes arbitrary external serialized input safe: the trusted writer
precondition remains. The optional igbinary serializer has no class
allowlist; a separate reviewed authenticated-payload design is necessary
before any broader use than the existing private trusted backend.
