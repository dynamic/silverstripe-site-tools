<% if $PageHeaderImage %>
    <div class="header">
        <% with $PageHeaderImage %>
            <img src="$Image.URL" alt="$Image.Title" class="img-fluid">
        <% end_with %>

        <% with $PageHeaderImage %>
            <% if $Title || $Content || $Top.Content || $HeaderLink %>
                <div class="slide-text">
                    <div class="inner">
                        <h1 class="element__title"><% if Title %>$Title<% else %>$Top.Title<% end_if %></h1>
                        <% if $Content || $Top.Content %>
                            <div class="typography"><% if $Content %>$Content<% else_if $Top.Content %>$Top.Content<% end_if %></div>
                        <% else_if $Top.SiteConfig.ReviewContent %>
                            <div class="typography missing">
                                <p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Aenean euismod bibendum laoreet. Proin gravida dolor sit amet lacus accumsan et viverra justo commodo. Proin sodales pulvinar sic tempor. Sociis natoque penatibus et magnis dis parturient montes, nascetur ridiculus mus. Nam fermentum, nulla luctus pharetra vulputate, felis tellus mollis orci, sed rhoncus pronin sapien nunc accuan eget.</p>
                            </div>
                        <% end_if %>
                        <% if $HeaderLink %><p class="mb-0"><a href="$HeaderLink.URL" class="btn btn-primary"><% if $HeaderLink.Title %>$HeaderLink.Title<% else %>Learn More<% end_if %></a></p><% end_if %>
                    </div>
                </div>
            <% end_if %>
        <% end_with %>
        <div class="header__overlay"></div>
    </div>
<% end_if %>
