when the pyri toolbar in the reading-interface.html is near the top of the page (when selecting text), it stays behind the top toolbar. fix its z-index.
it must be above: d-flex justify-content-start bg-light app-header theme-light
test with http://localhost/reading-interface?book_id=15