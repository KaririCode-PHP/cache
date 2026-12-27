# ADR-019: Require a Restrictive Native Serialization Class Allowlist

**Status:** Accepted by the maintainer on 2026-12-27 for the 7.0.0 candidate; release admission remains pending.

Specification 4.10.3 §23.4 prohibits the default which admits every class
when native deserialization is unavoidable. ADR-009 already guarantees
that the two package envelopes are included in restrictive lists, but the
original native serializer still accepted `true` and defaulted to it.

The smallest correction is to remove the boolean input entirely. The
constructor now accepts a list of application classes, empty by default;
only the two cache envelopes are implicitly included. Scalar and array
payloads remain compatible. Application object payloads require explicit
configuration. An unlisted class is not instantiated, including when
nested inside a package envelope. Existing incomplete-class behavior is
preserved, rather than changing another public contract in the same patch.

This is a breaking configuration and default-behavior change. An application
must enumerate the classes it needs and invalidate old cached objects that
cannot be read under the intended list. No native serialization option
makes arbitrary external serialized input safe: the trusted writer
precondition remains. The optional igbinary serializer has no class
allowlist; a separate reviewed authenticated-payload design is necessary
before any broader use than the existing private trusted backend.
