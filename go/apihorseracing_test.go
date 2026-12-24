package apihorseracing

import (
	"errors"
	"net/http"
	"net/http/httptest"
	"testing"
)

// No key and no network: a small made-up API answers on this machine.
func TestClient(t *testing.T) {
	var asked, key string
	status, body := 200, `{"meta":{"plan":"free","next_cursor":"abc"},"data":[]}`
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		asked, key = r.RequestURI, r.Header.Get("X-API-Key")
		w.WriteHeader(status)
		_, _ = w.Write([]byte(body))
	}))
	defer server.Close()

	if got := New("k").BaseURL; got != "https://api.apihorseracing.com" {
		t.Fatalf("every path has the version in it, so the usual address must not: %s", got)
	}
	api := New("test-key")
	for _, base := range []string{server.URL, server.URL + "/v1/"} {
		api.BaseURL = base
		r, err := api.ResultsYesterday(map[string]string{"region": "GB", "course": ""})
		if err != nil || asked != "/v1/results/yesterday?region=GB" || key != "test-key" || r.NextCursor() != "abc" {
			t.Fatalf("%s: %v, asked %s", base, err, asked)
		}
	}
	if _, err := api.RacesResult("id/1", nil); err != nil || asked != "/v1/races/id%2F1/result" {
		t.Fatalf("%v, asked %s", err, asked)
	}
	status, body = 403, `{"error":{"code":"upgrade_required","message":"Made-up reason."}}`
	var e *Error
	if _, err := api.MarketMovers(nil); !errors.As(err, &e) || e.Status != 403 || e.Code != "upgrade_required" {
		t.Fatalf("a refusal says why: %v", err)
	}
}
