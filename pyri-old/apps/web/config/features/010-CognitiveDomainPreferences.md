This is the feature for cognitive domain preferences.

Static model in: s3/static-model/cognitive-domain-preferences.html

This page is a continuation of the Personal Goals page in feature 009.
It is step 2 of the profile completion. The heading is analogical to the one in Step 1.

Section 1 is called Bloom's Taxonomy Levels. You have a list of cognitive levels for learning. The tags function as a checkbox list. Make them as bit flags in the user settings in a similar way to other bit flags in the database. Pull possible values with ajax call.
The preferred complexity level is a slider going from Basic to Advanced. Store as integer. Document in the api what each level means.

The next section is Learning style. We have a checkbox list with learning styles. They should be saved as bit flags in the db as well and pulled with an ajax call. The preferred level of interaction is an integer in the db. Document what values mean in the api.

The next section is Engagement Preferences. Follow the same logic as previous section.

Retrieve current values from the db with an ajax call. Create any tables and columns necessary. Add test data for test users.

Clicking on Next saves the form and performs client side and then server side validation. If successful, then it takes you to the next step. Refer to static page. Make it the same as in the 009 feature for consistency. Reuse code if possible.

Test with puppeteer and test db value updates. Check for errors on the page. Check if form submission correctly updates values. Check if returning to the page will show the saved values. Check if profile completion % is updated.