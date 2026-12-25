# Changelog

What changes in the API itself is in its [documentation](https://apihorseracing.com/documentation).

## 1.0.1

- Python: an answer that breaks off part way raises `ApiError`, like any other lost connection. Before, Python's own `IncompleteRead` came through.
- The JavaScript, PHP and Go clients are the same as in 1.0.0.

## 1.0.0

- The first release, with the JavaScript client on npm and the Python client on PyPI, both as `apihorseracing`.
- Calls now go to the right address in all four languages. Before, `/v1` was sent twice and every call failed. An address you set yourself may end in `/v1` or not.
- New: yesterday's results, the main call of a free key.
- Python and JavaScript: a connection that stops part way, or an answer that is not JSON, raises `ApiError`.
- Python: ids are made safe for the address.
- `pages()` stops if the same page comes twice.
