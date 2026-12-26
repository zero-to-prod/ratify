<?php

namespace Zerotoprod\Ratify;

/** What must be true of a subject. It is data. jsonSerialize() is `expectation`, its class, and then its public properties. */
interface Expectation extends Bindable {}
