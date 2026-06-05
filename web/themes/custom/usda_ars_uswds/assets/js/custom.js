setTimeout(function () {
  jQuery('ul.group-menu-links.about-us-block-links').find('li:first-child a').removeAttr('href');
  jQuery('ul.group-menu-links.research-block-links').find('li:first-child a').removeAttr('href');
  jQuery('ul.group-menu-links.about-us-block-links').find('li:first-child a').attr('id', 'aboutus-hover');
  jQuery('ul.group-menu-links.research-block-links').find('li:first-child a').attr('id', 'research-hover');

  if (jQuery(window).width() < 768) {
    jQuery('.usa-footer__primary-content--collapsible').removeClass('hidden');
  }

  jQuery('#aboutus-hover').on('click', function (e) {
    e.preventDefault();
    e.stopPropagation();
  
    const $parentaboutDiv = jQuery(this).closest('.location-about-us-block-menu');

    if ($parentaboutDiv.length) {
      $parentaboutDiv.find('.dropbutton-wrapper.dropbutton-multiple').toggleClass('open');
    } else {
      console.info('Class location-about-us-block-menu of Parent div in about us  block not found');
    }
  });

  jQuery('#research-hover').on('click', function (e) {
    e.preventDefault();
    e.stopPropagation();
  
    const $parentDiv = jQuery(this).closest('.location-research-block-menu');

    if ($parentDiv.length) {
      $parentDiv.find('.dropbutton-wrapper.dropbutton-multiple').toggleClass('open');
    } else {
      console.info('Class location-research-block-menu of Parent div in about us  block not found');
    }
  });

  var $navbar = jQuery('.usa-navbar');
  var $locationNameBlock = $navbar.find('.block-usda-ars-location-name-block');
  var $searchForm = jQuery('#search-block-form');
  var $headerLocationName = jQuery('h3.header-location-name');

 
  if (window.innerWidth > 932) {
    if ($locationNameBlock.length > 0 && $searchForm.length > 0) {
        $searchForm.css({
        'top': '-65px'
      });
    }
    if ($headerLocationName.length > 0) {
      $headerLocationName.css('padding-left', '20px');
    }
  } else {
    var $searchForm = jQuery('#search-block-form');
    if ($searchForm.length > 0) {
      $searchForm.css({
        'position': '',
        'bottom': ''
      });
    }

  }
 

  // Check if body does not have the "node-type-staff" class
if (!jQuery('body').hasClass('node-type-staff')) {
  console.log("Accordion functionality enabled.");

  // Loop through each element with the class 'location-staff-list-leader-line'
  document.querySelectorAll('.location-staff-list-leader-line').forEach(item => {
      console.log("Setting up accordion for:", item);

      // Create the toggle section
      const toggleSpan = document.createElement('span');
      toggleSpan.classList.add('accordion-toggle');
     
      // Create the plus-minus icon
      const plusMinusIcon = document.createElement('span');
      plusMinusIcon.classList.add('plus-minus-icon');
      plusMinusIcon.textContent = '+'; // Default to "+" symbol
     
      // Append the plus-minus icon to the toggle span
      toggleSpan.appendChild(plusMinusIcon);

      // Append the toggle span to the item (usually an h3 element or similar)
      item.appendChild(toggleSpan);

      // Set up the initial display state for the next sibling content (accordion content)
      const content = item.nextElementSibling;
      if (content) {
          content.style.display = "none"; // Hide content initially
      }

      // Add click event listener for toggling
      toggleSpan.addEventListener('click', () => {
          const icon = toggleSpan.querySelector('.plus-minus-icon');
         
          // Toggle the display of the content
          if (content.style.display === "none") {
              content.style.display = "block"; // Show content
              icon.textContent = "-"; // Change icon to minus
          } else {
              content.style.display = "none"; // Hide content
              icon.textContent = "+"; // Change icon back to plus
          }
      });
  });
} else {
  console.log("Accordion functionality disabled for node-type-staff.");
  // Ensure all elements are displayed if the "node-type-staff" class is present
  document.querySelectorAll('.location-staff-list-leader-line').forEach(item => {
      const content = item.nextElementSibling;
      if (content) {
          content.style.display = "block"; // Ensure content is shown
      }
  });
  setTimeout(function() {
    jQuery('.location-staff-block-container .views-element-container').css('display', 'block');
    console.log("Exuction delay");
  }, 1000);
  
}
 
 
}, 500);

(function ($, Drupal) {
  Drupal.behaviors.customMenuAdjustment = {
    attach: function (context, settings) {
      var checkExist = setInterval(function () {
        if (jQuery(".location-name-block-container", context).length > 0) {
          console.log("location-name-block-container found!");

          if (jQuery(".primary-menu-right", context).length > 0) {
            console.log("primary-menu-right found! Adding top: 35px");
            jQuery(".primary-menu-right", context).css("top", "35px");

            // Stop checking after applying the style
            clearInterval(checkExist);
          } else {
            console.log("primary-menu-right not found yet.");
          }
        } else {
          console.log("location-name-block-container not found yet.");
        }
      }, 100); // Check every 500ms
    }
  };
})(jQuery, Drupal);
